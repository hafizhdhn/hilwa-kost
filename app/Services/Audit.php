<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

/**
 * Pencatat jejak audit (FR-52, SEC-14). Data sensitif tidak pernah dimasukkan.
 */
final class Audit
{
    /** Kolom yang selalu disamarkan di jejak audit. */
    public const SAMARKAN = ['nik', 'no_kk', 'no_hp', 'alamat_asal', 'kontak_darurat', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'nik_hash', 'no_hp_hash', 'token_hash'];

    public static function catat(string $logName, string $deskripsi, ?Model $subjek = null, array $properti = [], ?Model $pelaku = null): void
    {
        $logger = activity($logName)->withProperties($properti);
        if ($subjek) {
            $logger->performedOn($subjek);
        }
        if ($pelaku) {
            $logger->causedBy($pelaku);
        }
        $logger->log($deskripsi);
    }

    /**
     * @param  array<string, mixed>|null  $nilai
     * @return array<string, mixed>|null
     */
    public static function samarkan(?array $nilai): ?array
    {
        if ($nilai === null) {
            return null;
        }
        foreach ($nilai as $k => $v) {
            if (in_array($k, self::SAMARKAN, true)) {
                $nilai[$k] = $v === null ? null : '(disamarkan)';
            } elseif (is_array($v)) {
                $nilai[$k] = self::samarkan($v);
            }
        }

        return $nilai;
    }
}
