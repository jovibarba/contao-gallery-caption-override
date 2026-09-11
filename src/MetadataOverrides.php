<?php

declare(strict_types=1);

namespace Jovibarba\ContaoGalleryCaption;

/**
 * Decodes the JSON stored in tl_content.multiSRCCaptions into a per-image
 * map of metadata overrides. Shared between GalleryFileTree (which displays
 * the stored values as editable fields) and GalleryController (which applies
 * them at render time), so the format only needs to be understood in one
 * place.
 */
final class MetadataOverrides
{
    /**
     * @return array<string, array{caption?: string, alt?: string, title?: string}>
     */
    public static function decode(string|null $json): array
    {
        $data = json_decode((string) $json, true);

        if (!\is_array($data)) {
            return [];
        }

        $result = [];

        foreach ($data as $uuid => $value) {
            if (!\is_string($uuid)) {
                continue;
            }

            // Backward compatibility: entries written before alt/title
            // support was added are a plain caption string, not an array.
            if (\is_string($value)) {
                $value = '' !== $value ? ['caption' => $value] : [];
            }

            if (!\is_array($value)) {
                continue;
            }

            $entry = array_intersect_key($value, array_flip(['caption', 'alt', 'title']));
            $entry = array_filter($entry, static fn ($v): bool => \is_string($v) && '' !== $v);

            if ($entry) {
                $result[strtolower($uuid)] = $entry;
            }
        }

        return $result;
    }
}
