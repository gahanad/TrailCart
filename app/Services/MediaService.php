<?php

declare(strict_types=1);

namespace TrailCart\Services;

/**
 * Provides safe progressive WebP fallback lookup without replacing or deleting
 * existing image assets. Works purely by checking sibling .webp files under public/.
 */
class MediaService
{
    private const RASTER_EXTENSIONS = ['png', 'jpg', 'jpeg'];

    /**
     * Returns a web-relative .webp URL if a sibling .webp file exists on disk
     * for a local raster image URL (e.g. /assets/images/foo.png -> /assets/images/foo.webp).
     * Returns null for SVGs, external URLs, or when no .webp sibling exists.
     */
    public static function webpAlternative(string $imageUrl): ?string
    {
        $trimmed = trim($imageUrl);
        if ($trimmed === '' || !str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//')) {
            return null;
        }

        $path = parse_url($trimmed, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || str_contains($path, '..')) {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::RASTER_EXTENSIONS, true)) {
            return null;
        }

        $webpPath = preg_replace('/\.(png|jpe?g)$/i', '.webp', $path);
        if (!is_string($webpPath) || $webpPath === $path) {
            return null;
        }

        $publicRoot = realpath(dirname(__DIR__, 2) . '/public');
        if ($publicRoot === false) {
            return null;
        }

        $candidate = realpath($publicRoot . $webpPath);
        if (
            $candidate !== false
            && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR)
            && is_file($candidate)
        ) {
            return $webpPath;
        }

        return null;
    }
}
