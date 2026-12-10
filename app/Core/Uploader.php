<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Secure image upload: checks upload error, size, real MIME (finfo + getimagesize), dimensions,
 * then re-encodes through GD (stripping metadata / embedded payloads) under a random filename.
 */
final class Uploader
{
    private const ALLOWED = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    public static function image(array $file, string $subdir = 'covers', int $maxWidth = 800): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new BusinessException('The file could not be uploaded (error code ' . (int) ($file['error'] ?? -1) . ').');
        }
        $maxBytes = (int) Config::get('security.upload_max_kb', 2048) * 1024;
        if ($file['size'] > $maxBytes || $file['size'] <= 0) {
            throw new BusinessException('Image must be smaller than ' . (int) ($maxBytes / 1024) . ' KB.');
        }
        $tmp = $file['tmp_name'];
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp)) {
            throw new BusinessException('Invalid upload.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::ALLOWED[$mime])) {
            throw new BusinessException('Only JPG, PNG, WEBP or GIF images are allowed.');
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[0] < 20 || $info[1] < 20 || $info[0] > 6000 || $info[1] > 6000) {
            throw new BusinessException('The file is not a valid image or its dimensions are out of range.');
        }
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png'  => @imagecreatefrompng($tmp),
            'image/webp' => @imagecreatefromwebp($tmp),
            'image/gif'  => @imagecreatefromgif($tmp),
        };
        if (!$src) {
            throw new BusinessException('The image could not be processed.');
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        if ($w > $maxWidth) {
            $nh = (int) round($h * $maxWidth / $w);
            $dst = imagecreatetruecolor($maxWidth, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }
        $dir = PUBLIC_PATH . '/uploads/' . $subdir;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = bin2hex(random_bytes(16)) . '.jpg';
        // Flatten onto white (handles transparency) and save as JPEG.
        $out = imagecreatetruecolor(imagesx($src), imagesy($src));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopy($out, $src, 0, 0, 0, 0, imagesx($src), imagesy($src));
        imagejpeg($out, $dir . '/' . $name, 85);
        imagedestroy($src);
        imagedestroy($out);
        return 'uploads/' . $subdir . '/' . $name;
    }
}
