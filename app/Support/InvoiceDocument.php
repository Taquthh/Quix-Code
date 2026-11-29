<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * Data identitas untuk dokumen invoice (T2-06): satu sumber untuk halaman cetak dan PDF
 * sehingga isi keduanya selalu sama.
 */
final class InvoiceDocument
{
    /**
     * @return array{
     *     company: array{name: string, address: ?string, npwp: ?string},
     *     bank: array{name: ?string, account_name: ?string, account_number: ?string},
     *     footers: array{id: string, en: string}
     * }
     */
    public static function data(): array
    {
        $settings = Setting::query()
            ->whereIn('key', [
                'company.name', 'company.address', 'company.npwp',
                'bank.name', 'bank.account_name', 'bank.account_number',
                'invoice.footer.id', 'invoice.footer.en',
            ])
            ->get()
            ->mapWithKeys(function (Setting $setting): array {
                $value = $setting->getAttribute('value');

                return [$setting->key => is_array($value) ? (string) ($value['value'] ?? '') : (string) $value];
            });

        return [
            'company' => [
                'name' => $settings->get('company.name') ?: (string) config('app.name'),
                'address' => $settings->get('company.address'),
                'npwp' => $settings->get('company.npwp'),
            ],
            'bank' => [
                'name' => $settings->get('bank.name'),
                'account_name' => $settings->get('bank.account_name'),
                'account_number' => $settings->get('bank.account_number'),
            ],
            'footers' => [
                'id' => (string) $settings->get('invoice.footer.id', __('projects.invoice.document_footer', [], 'id')),
                'en' => (string) $settings->get('invoice.footer.en', __('projects.invoice.document_footer', [], 'en')),
            ],
        ];
    }
}
