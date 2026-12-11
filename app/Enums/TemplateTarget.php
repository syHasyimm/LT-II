<?php

namespace App\Enums;

/** Sasaran template ID Card / Sertifikat (FR-TPL-03). */
enum TemplateTarget: string
{
    case Peserta = 'peserta';
    case Pembina = 'pembina';
    case All = 'all';
    case Panitia = 'panitia';

    /** Panitia hanya punya ID Card; sertifikat panitia bukan bagian fitur ini. */
    public const PANITIA_ID_CARD_ONLY = 'Sasaran Panitia hanya untuk template ID Card.';

    public function label(): string
    {
        return match ($this) {
            self::Peserta => 'Peserta',
            self::Pembina => 'Pembina',
            self::All => 'Peserta & pembina',
            self::Panitia => 'Panitia',
        };
    }

    public static function forRole(MemberRole $role): self
    {
        return $role === MemberRole::Pembina ? self::Pembina : self::Peserta;
    }
}
