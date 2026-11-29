#!/usr/bin/env node
/**
 * Pemeriksa performa etalase publik (T6-06, Gate Tahap 6).
 *
 * Menjalankan Lighthouse mobile (bawaan Lighthouse: emulasi ponsel + throttling 4G lambat) untuk
 * Home, Services, dan Works di /id dan /en, lalu gagal (exit 1) bila skor < 90, LCP >= 2,5 dtk,
 * atau CLS > 0,1. Hasilnya ditulis ke docs/performance-report.md sebagai bukti Gate.
 *
 * Pemakaian (butuh Chrome/Chromium terpasang dan situs berjalan, idealnya build produksi di staging):
 *   npm run perf -- --base=https://staging.contoh.id
 *   node scripts/lighthouse-check.mjs --base=http://127.0.0.1:8000 --runs=3
 *   node scripts/lighthouse-check.mjs --input=storage/lighthouse   # evaluasi ulang JSON yang sudah ada
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, readdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

export const THRESHOLDS = { minScore: 90, maxLcpMs: 2500, maxCls: 0.1 };
export const DEFAULT_PATHS = ['/id', '/id/services', '/id/works', '/en', '/en/services', '/en/works'];

/** Ubah satu laporan Lighthouse (LHR) menjadi ringkasan lulus/gagal. */
export function evaluate(lhr, thresholds = THRESHOLDS) {
    const score = Math.round((lhr?.categories?.performance?.score ?? 0) * 100);
    const lcp = lhr?.audits?.['largest-contentful-paint']?.numericValue ?? Number.POSITIVE_INFINITY;
    const cls = lhr?.audits?.['cumulative-layout-shift']?.numericValue ?? Number.POSITIVE_INFINITY;
    const tbt = lhr?.audits?.['total-blocking-time']?.numericValue ?? Number.POSITIVE_INFINITY;
    const failures = [];

    if (score < thresholds.minScore) failures.push(`skor ${score} < ${thresholds.minScore}`);
    if (!(lcp < thresholds.maxLcpMs)) failures.push(`LCP ${Math.round(lcp)} ms >= ${thresholds.maxLcpMs} ms`);
    if (!(cls <= thresholds.maxCls)) failures.push(`CLS ${cls.toFixed(3)} > ${thresholds.maxCls}`);

    return {
        url: lhr?.finalDisplayedUrl ?? lhr?.finalUrl ?? lhr?.requestedUrl ?? '(tidak diketahui)',
        score,
        lcp,
        cls,
        tbt,
        pass: failures.length === 0,
        failures,
    };
}

/** Ambil hasil median (berdasarkan skor) dari beberapa kali jalan agar tidak terkecoh noise. */
export function median(results) {
    const sorted = [...results].sort((a, b) => a.score - b.score);

    return sorted[Math.floor(sorted.length / 2)];
}

export function renderReport(results, meta = {}) {
    const lines = [
        '# Laporan Lighthouse (mobile) — T6-06',
        '',
        `Tanggal: ${meta.date ?? new Date().toISOString()}`,
        `Basis URL: ${meta.base ?? '(dari berkas JSON)'}`,
        `Ambang: skor ≥ ${THRESHOLDS.minScore}, LCP < ${THRESHOLDS.maxLcpMs / 1000} dtk, CLS ≤ ${THRESHOLDS.maxCls}`,
        '',
        '| URL | Skor | LCP (dtk) | CLS | TBT (ms) | Hasil |',
        '| --- | ---: | ---: | ---: | ---: | --- |',
    ];

    for (const r of results) {
        lines.push(
            `| ${r.url} | ${r.score} | ${(r.lcp / 1000).toFixed(2)} | ${r.cls.toFixed(3)} | ${Math.round(r.tbt)} | ${r.pass ? 'Lulus' : 'Gagal: ' + r.failures.join('; ')} |`,
        );
    }

    const allPass = results.length > 0 && results.every((r) => r.pass);
    lines.push('', `Kesimpulan: ${allPass ? 'LULUS — semua halaman memenuhi ambang.' : 'BELUM LULUS — perbaiki halaman bertanda Gagal.'}`, '');

    return lines.join('\n');
}

function parseArgs(argv) {
    const args = {};

    for (const arg of argv) {
        const match = /^--([\w-]+)(?:=(.*))?$/.exec(arg);
        if (match) args[match[1]] = match[2] ?? 'true';
    }

    return args;
}

function runLighthouse(url) {
    const dir = join(tmpdir(), `quix-lh-${Date.now()}-${Math.random().toString(36).slice(2)}`);
    mkdirSync(dir, { recursive: true });
    const out = join(dir, 'report.json');

    // Pakai Lighthouse lokal bila sudah terpasang (npm i -D lighthouse) agar tidak butuh unduhan lewat npx.
    const localBin = join(process.cwd(), 'node_modules', '.bin', 'lighthouse');
    const lhArgs = [
        url,
        '--output=json',
        `--output-path=${out}`,
        '--only-categories=performance',
        '--chrome-flags=--headless=new --no-sandbox',
        '--quiet',
        '--no-enable-error-reporting',
    ];

    if (existsSync(localBin)) {
        execFileSync(localBin, lhArgs, { stdio: ['ignore', 'inherit', 'inherit'] });
    } else {
        execFileSync('npx', ['--yes', 'lighthouse', ...lhArgs], { stdio: ['ignore', 'inherit', 'inherit'] });
    }

    return JSON.parse(readFileSync(out, 'utf8'));
}

function main() {
    const args = parseArgs(process.argv.slice(2));
    const outFile = args.out ?? 'docs/performance-report.md';
    let results = [];
    let base = args.base ?? process.env.LIGHTHOUSE_BASE_URL;

    if (args.input) {
        results = readdirSync(args.input)
            .filter((name) => name.endsWith('.json'))
            .map((name) => evaluate(JSON.parse(readFileSync(join(args.input, name), 'utf8'))));
    } else {
        if (!base) {
            console.error('Wajib mengisi --base=<url situs> atau LIGHTHOUSE_BASE_URL (mis. URL staging produksi).');
            process.exit(2);
        }

        base = base.replace(/\/+$/, '');
        const paths = (args.paths ? args.paths.split(',') : DEFAULT_PATHS).map((p) => p.trim()).filter(Boolean);
        const runs = Math.max(1, Number.parseInt(args.runs ?? '1', 10) || 1);

        for (const path of paths) {
            const url = base + path;
            const attempts = [];

            for (let i = 0; i < runs; i += 1) {
                console.log(`Lighthouse ${url} (jalan ${i + 1}/${runs})`);
                attempts.push(evaluate(runLighthouse(url)));
            }

            results.push(median(attempts));
        }
    }

    if (results.length === 0) {
        console.error('Tidak ada hasil Lighthouse untuk dievaluasi.');
        process.exit(2);
    }

    const report = renderReport(results, { base });
    writeFileSync(outFile, report);
    console.log(report);
    console.log(`Laporan ditulis ke ${outFile}`);
    process.exit(results.every((r) => r.pass) ? 0 : 1);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    main();
}
