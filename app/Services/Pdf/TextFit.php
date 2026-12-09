<?php

namespace App\Services\Pdf;

/**
 * Perkecil ukuran font field teks satu baris bila teks terlalu panjang untuk
 * lebarnya (misalnya nama dengan gelar), sampai minimal 40% ukuran asli.
 * Lebar teks diperkirakan dari rata-rata lebar karakter per jenis font.
 */
class TextFit
{
    private const PT_TO_MM = 0.3528;

    /** Batas terkecil pengecilan, relatif terhadap ukuran asli. */
    private const MIN_SCALE = 0.4;

    /**
     * Jarak dari atas kotak ke tengah huruf kapital di dompdf (em, line-height
     * 1.2), diukur dari PDF hasil render. Dompdf menaruh baseline lebih rendah
     * daripada browser, dan besarnya berbeda per font.
     */
    private const CAP_CENTER = [
        'display' => 1.05,
        'sans' => 0.95,
        'mono' => 0.95,
        'raleway' => 0.88,
    ];

    /** Rata-rata lebar karakter relatif terhadap ukuran font (em). */
    private const CHAR_WIDTH = [
        'display' => 0.54,
        'sans' => 0.56,
        'mono' => 0.6,
        'raleway' => 0.6,
    ];

    /**
     * @param  array<string, mixed>  $field
     */
    public static function size(string $text, array $field): float
    {
        $size = (float) ($field['size'] ?? 8);

        if ($text === '' || str_contains($text, "\n")) {
            return $size;
        }

        $sizeMm = $size * self::PT_TO_MM;
        $singleLine = (float) $field['h'] < $sizeMm * 1.2 * 1.9;

        if (! $singleLine) {
            return $size;
        }

        $factor = self::CHAR_WIDTH[$field['font'] ?? 'sans'] ?? 0.56;

        if (! empty($field['uppercase'])) {
            $text = mb_strtoupper($text);
            $factor += 0.08;
        }

        if ((int) ($field['weight'] ?? 400) >= 700) {
            $factor += 0.03;
        }

        $perChar = $factor + (float) ($field['letter_spacing'] ?? 0);
        $available = (float) $field['w'] - (! empty($field['bg']) ? $sizeMm * 1.2 : 0);
        $estimated = mb_strlen($text) * $perChar * $sizeMm;

        if ($estimated <= $available) {
            return $size;
        }

        return round(max($size * self::MIN_SCALE, $size * $available / $estimated), 2);
    }

    /**
     * Geser ke bawah (mm) untuk teks yang diperkecil, supaya tetap di tengah
     * baris ukuran aslinya. Nol untuk teks yang tidak diperkecil atau berlatar.
     *
     * @param  array<string, mixed>  $field
     */
    public static function offset(string $text, array $field): float
    {
        $size = (float) ($field['size'] ?? 8);
        $fitted = self::size($text, $field);

        if (! empty($field['bg']) || $fitted >= $size) {
            return 0.0;
        }

        $center = self::CAP_CENTER[$field['font'] ?? 'sans'] ?? 0.95;

        return round(($size - $fitted) * self::PT_TO_MM * $center, 3);
    }
}
