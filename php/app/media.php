<?php
// Uppladdade bilder skalas om med GD och sparas som JPG (foton) eller PNG
// (logotyper, behåller transparens). Videor sparas som de är.

declare(strict_types=1);

final class UploadError extends RuntimeException {}

const TOO_BIG = 'Filen är för stor (max 20 MB för bilder, 80 MB för video).';

/** En uppladdad fil från $_FILES, eller null om ingen valdes. Kastar UploadError vid fel. */
function upload_file(?array $f): ?array
{
    if (!$f || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new UploadError(TOO_BIG);
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new UploadError('Filen kunde inte laddas upp.');
    return $f;
}
/** Alla filer i ett fält med flera filer (name="images[]"). */
function upload_files(?array $f): array
{
    if (!$f || !is_array($f['name'] ?? null)) return ($one = upload_file($f)) ? [$one] : [];
    $out = [];
    foreach (array_keys($f['name']) as $i) {
        $x = upload_file(['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]]);
        if ($x) $out[] = $x;
    }
    return $out;
}

function is_image_file(array $f): bool
{
    $info = @getimagesize($f['tmp_name']);
    return $info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP, defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : -1], true);
}

/** Sparar en uppladdad bild (eller en fil på disk) och returnerar adressen /uploads/… */
function save_image(?array $f, bool $logo = false): ?string
{
    if (!$f) return null;
    return save_image_path($f['tmp_name'], $logo);
}
function save_image_path(string $file, bool $logo = false): string
{
    @ini_set('memory_limit', '512M');
    $info = @getimagesize($file);
    if (!$info) throw new UploadError('Filen är inte en bild som kan läsas. Prova JPG eller PNG.');
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_PNG => @imagecreatefrompng($file),
        IMAGETYPE_GIF => @imagecreatefromgif($file),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
        IMAGETYPE_BMP => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($file) : false,
        default => (defined('IMAGETYPE_AVIF') && $info[2] === IMAGETYPE_AVIF && function_exists('imagecreatefromavif')) ? @imagecreatefromavif($file) : false,
    };
    if (!$src) throw new UploadError('Bilden kunde inte läsas. Prova JPG eller PNG.');

    // Mobilbilder kan ligga på sidan; vrid dem rätt enligt EXIF.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($file)['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
    }

    if ($logo) $src = trim_logo($src);
    [$maxW, $maxH] = $logo ? [600, 300] : [1800, 1800];
    $w = imagesx($src); $h = imagesy($src);
    $scale = min(1, $maxW / $w, $maxH / $h);
    $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    if ($logo) {
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    $name = id() . ($logo ? '.png' : '.jpg');
    $ok = $logo ? imagepng($dst, UPLOAD_DIR . '/' . $name, 9) : imagejpeg($dst, UPLOAD_DIR . '/' . $name, 82);
    imagedestroy($dst);
    if (!$ok) throw new UploadError('Bilden kunde inte sparas.');
    return '/uploads/' . $name;
}

// Tar bort tomma kanter (genomskinliga eller vita) runt en logga, så att själva loggan fyller rutan på sidan.
function trim_logo($im)
{
    if (!function_exists('imagecropauto')) return $im;
    $c = @imagecropauto($im, IMG_CROP_TRANSPARENT);
    if ($c && imagesx($c) >= 8 && imagesy($c) >= 8) { imagedestroy($im); $im = $c; }
    $c = @imagecropauto($im, IMG_CROP_THRESHOLD, 8.0, 0xFFFFFF);
    if ($c && imagesx($c) >= 8 && imagesy($c) >= 8) { imagedestroy($im); $im = $c; }
    return $im;
}
// Storleken på en uppladdad bild (bredd, höjd), eller null.
function image_dims(string $url): ?array
{
    static $cache = [];
    if (!str_starts_with($url, '/uploads/')) return null;
    if (!array_key_exists($url, $cache)) { $i = @getimagesize(UPLOAD_DIR . '/' . basename($url)); $cache[$url] = $i ? [$i[0], $i[1]] : null; }
    return $cache[$url];
}

function remove_image(?string $url): void
{
    if ($url && str_starts_with($url, '/uploads/')) {
        $p = UPLOAD_DIR . '/' . basename($url);
        if (is_file($p)) @unlink($p);
    }
}

const VIDEO_EXT = ['video/mp4' => '.mp4', 'video/webm' => '.webm', 'video/quicktime' => '.mov'];
function save_video(array $f): string
{
    $mime = function_exists('finfo_open') ? (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : (string) $f['type'];
    $ext = VIDEO_EXT[$mime] ?? null;
    if (!$ext) throw new UploadError('Videon måste vara mp4, webm eller mov.');
    $name = id() . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) throw new UploadError('Videon kunde inte sparas.');
    return '/uploads/' . $name;
}
