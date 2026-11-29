<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Middleware\SetLocale;
use App\Models\CaseStudy;
use App\Support\Audit\HtmlInspector;
use App\Support\Audit\PlaceholderScanner;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Memeriksa seluruh etalase publik tanpa jaringan: merender setiap halaman /id dan /en lewat kernel HTTP,
 * lalu memeriksa tautan internal (status dan anchor `#id`) serta sisa placeholder (T6-10, Gate Tahap 6).
 * Tautan eksternal hanya diperiksa bila diminta (`$external = true`).
 */
class PublicSiteAuditor
{
    private const PAGE_PATHS = ['', '/services', '/works', '/about', '/faq', '/start-project', '/privacy', '/terms'];

    private const MAX_PAGES = 300;

    /** @var array<string, array{status: int, html: string|null}> */
    private array $responses = [];

    /** @var array<string, list<string>> */
    private array $idCache = [];

    public function __construct(private readonly HttpKernel $kernel) {}

    /**
     * @return array{pages: int, links: int, external: int, broken: list<string>, placeholders: list<string>}
     */
    public function audit(bool $external = false): array
    {
        $this->responses = [];
        $this->idCache = [];
        $locale = app()->getLocale();

        try {
            return $this->crawl($external);
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * @return array{pages: int, links: int, external: int, broken: list<string>, placeholders: list<string>}
     */
    private function crawl(bool $checkExternal): array
    {
        $baseHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        /** @var list<string> $queue */
        $queue = [];
        $slugs = CaseStudy::query()->published()->orderBy('slug')->pluck('slug')->all();

        foreach (SetLocale::SUPPORTED as $locale) {
            foreach (self::PAGE_PATHS as $path) {
                $queue[] = '/'.$locale.$path;
            }

            foreach ($slugs as $slug) {
                $queue[] = '/'.$locale.'/works/'.$slug;
            }
        }

        $broken = [];
        $placeholders = [];
        $visited = [];
        $checkedTargets = [];
        $externalLinks = [];

        foreach (['/sitemap.xml', '/robots.txt'] as $extra) {
            $status = $this->fetch($extra)['status'];

            if ($status === 0 || $status >= 400) {
                $broken[] = "{$extra}: HTTP {$status}";
            }
        }

        while ($queue !== [] && count($visited) < self::MAX_PAGES) {
            $path = (string) array_shift($queue);

            if (isset($visited[$path])) {
                continue;
            }

            $visited[$path] = true;
            $response = $this->fetch($path);

            if ($response['status'] === 0 || $response['status'] >= 400) {
                $broken[] = "{$path}: halaman gagal dimuat (HTTP {$response['status']})";

                continue;
            }

            if ($response['html'] === null) {
                continue;
            }

            $info = HtmlInspector::inspect($response['html']);

            foreach (PlaceholderScanner::scan($info['text'], $info['links']) as $finding) {
                $placeholders[] = "{$path}: {$finding}";
            }

            foreach (array_unique($info['links']) as $href) {
                $target = $this->resolve($href, $path, $baseHost);

                if ($target === null) {
                    continue;
                }

                if ($target['external'] !== null) {
                    $externalLinks[$target['external']] = $path;

                    continue;
                }

                if ($target['path'] === null) {
                    $broken[] = "{$path}: tautan tidak valid \"{$href}\"";

                    continue;
                }

                $targetPath = $target['path'];
                $checkedTargets[$targetPath] = true;
                $linked = $this->fetch($targetPath);

                if ($linked['status'] === 0 || $linked['status'] >= 400) {
                    $broken[] = "{$path}: tautan \"{$href}\" menghasilkan HTTP {$linked['status']}";

                    continue;
                }

                $fragment = $target['fragment'];

                if ($fragment !== null && $fragment !== '' && $linked['html'] !== null && ! in_array($fragment, $this->idsFor($targetPath), true)) {
                    $broken[] = "{$path}: anchor \"#{$fragment}\" tidak ada di {$targetPath}";
                }

                if (! isset($visited[$targetPath]) && preg_match('#^/(?:id|en)(?:[/?]|$)#', $targetPath) === 1) {
                    $queue[] = $targetPath;
                }
            }
        }

        if ($checkExternal) {
            foreach ($externalLinks as $url => $from) {
                $problem = $this->checkExternal((string) $url);

                if ($problem !== null) {
                    $broken[] = "{$from}: tautan eksternal \"{$url}\" {$problem}";
                }
            }
        }

        return [
            'pages' => count($visited),
            'links' => count($checkedTargets),
            'external' => count($externalLinks),
            'broken' => array_values(array_unique($broken)),
            'placeholders' => array_values(array_unique($placeholders)),
        ];
    }

    /**
     * @return array{path: string|null, fragment: string|null, external: string|null}|null null = lewati (mailto, tel, kosong)
     */
    private function resolve(string $href, string $currentPath, string $baseHost): ?array
    {
        $href = trim($href);

        if ($href === '' || preg_match('#^(?:mailto:|tel:|javascript:|data:)#i', $href) === 1) {
            return null;
        }

        if (str_starts_with($href, '#')) {
            return ['path' => $currentPath, 'fragment' => substr($href, 1), 'external' => null];
        }

        $parts = parse_url($href);

        if ($parts === false) {
            return ['path' => null, 'fragment' => null, 'external' => null];
        }

        if (isset($parts['host']) && strtolower($parts['host']) !== $baseHost) {
            $scheme = strtolower($parts['scheme'] ?? 'https');

            return in_array($scheme, ['http', 'https'], true)
                ? ['path' => null, 'fragment' => null, 'external' => explode('#', $href, 2)[0]]
                : null;
        }

        $path = $parts['path'] ?? '';

        if ($path === '') {
            $path = (string) parse_url($currentPath, PHP_URL_PATH);
        } elseif (! str_starts_with($path, '/')) {
            $path = rtrim(dirname((string) parse_url($currentPath, PHP_URL_PATH)), '/').'/'.$path;
        }

        if (isset($parts['query']) && $parts['query'] !== '') {
            $path .= '?'.$parts['query'];
        } elseif (! isset($parts['path']) && str_contains($currentPath, '?')) {
            $path = $currentPath;
        }

        return ['path' => $path, 'fragment' => $parts['fragment'] ?? null, 'external' => null];
    }

    /**
     * @return list<string>
     */
    private function idsFor(string $path): array
    {
        if (! isset($this->idCache[$path])) {
            $this->idCache[$path] = HtmlInspector::inspect($this->fetch($path)['html'] ?? '')['ids'];
        }

        return $this->idCache[$path];
    }

    /**
     * @return array{status: int, html: string|null}
     */
    private function fetch(string $path): array
    {
        if (isset($this->responses[$path])) {
            return $this->responses[$path];
        }

        $original = app()->bound('request') ? app('request') : null;
        $result = ['status' => 0, 'html' => null];

        try {
            $request = Request::create(rtrim((string) config('app.url'), '/').$path, 'GET');
            $response = $this->kernel->handle($request);
            $type = (string) $response->headers->get('Content-Type', '');

            $result = [
                'status' => $response->getStatusCode(),
                'html' => str_contains($type, 'text/html') ? (string) $response->getContent() : null,
            ];
        } catch (Throwable) {
            // dibiarkan: status 0 dilaporkan sebagai halaman gagal dimuat
        } finally {
            if ($original !== null) {
                app()->instance('request', $original);
                Facade::clearResolvedInstance('request');
            }
        }

        return $this->responses[$path] = $result;
    }

    private function checkExternal(string $url): ?string
    {
        try {
            $response = Http::timeout(8)->withUserAgent('QuixCodeLinkCheck/1.0')->head($url);

            if (in_array($response->status(), [403, 405], true)) {
                $response = Http::timeout(8)->withUserAgent('QuixCodeLinkCheck/1.0')->get($url);
            }

            return $response->status() >= 400 ? "menghasilkan HTTP {$response->status()}" : null;
        } catch (Throwable) {
            return 'tidak terjangkau';
        }
    }
}
