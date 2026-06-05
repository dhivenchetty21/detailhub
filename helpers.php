<?php

function listingImagePlaceholderSvg(): string
{
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" style="position:relative;z-index:1;" aria-hidden="true">'
        . '<rect x="3" y="5" width="18" height="14" rx="2"/>'
        . '<circle cx="8.5" cy="10" r="1.5"/>'
        . '<path d="M3 16l5-5 4 4 3-3 6 6"/></svg>';
}

/** True when uploads/… file exists on disk (DB path alone is not enough). */
function listingImageFileExists(string $relativePath): bool
{
    return listingResolveImageFile($relativePath) !== null;
}

/**
 * Resolve DB path to a real file (handles missing extensions e.g. uploads/Coating → Coating.jpg).
 */
function listingResolveImageFile(string $relativePath): ?string
{
    $relativePath = trim(str_replace('\\', '/', $relativePath));
    if ($relativePath === '' || str_contains($relativePath, '..')) {
        return null;
    }

    $root = realpath(__DIR__ . '/..') ?: (__DIR__ . '/..');
    $try  = function (string $rel) use ($root): ?string {
        $full = $root . '/' . ltrim($rel, '/');
        return is_file($full) ? $rel : null;
    };

    if ($found = $try($relativePath)) {
        return $found;
    }

    $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
    if ($ext === '') {
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $e) {
            if ($found = $try($relativePath . '.' . $e)) {
                return $found;
            }
        }
    }

    return null;
}

/** Normalize status column (MySQL may return STATUS vs status). */
function normalizeListingRow(array $row): array
{
    if ((!isset($row['status']) || $row['status'] === '' || $row['status'] === null)
        && isset($row['STATUS'])) {
        $row['status'] = $row['STATUS'];
    }
    if (isset($row['status'])) {
        $row['status'] = strtolower(trim((string) $row['status']));
    }
    return $row;
}

function listingStatusIsLive(array $listing): bool
{
    $listing = normalizeListingRow($listing);
    return ($listing['status'] ?? '') === 'live';
}

/**
 * Prefer image_url, then image_path — only if the file actually exists under uploads/.
 */
function listingImageFromRow(array $listing): ?string
{
    $candidates = [];
    $url  = trim((string) ($listing['image_url'] ?? ''));
    $path = trim((string) ($listing['image_path'] ?? ''));
    if ($url !== '') {
        $candidates[] = $url;
    }
    if ($path !== '' && $path !== $url) {
        $candidates[] = $path;
    }
    foreach ($candidates as $candidate) {
        if ($resolved = listingResolveImageFile($candidate)) {
            return $resolved;
        }
    }
    return null;
}

function listingImageHtml(?string $imageUrl, string $alt = 'Product'): string
{
    $resolved = $imageUrl ? listingResolveImageFile($imageUrl) : null;
    if ($resolved) {
        $src = htmlspecialchars($resolved);
        $altAttr = htmlspecialchars($alt);
        return '<img src="' . $src . '" alt="' . $altAttr . '" loading="lazy"'
            . ' style="width:100%;height:100%;object-fit:cover;position:relative;z-index:1;"'
            . ' onerror="this.style.display=\'none\'">';
    }
    return listingImagePlaceholderSvg();
}

function appUrl(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $appRoot = realpath(__DIR__ . '/..');
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
        if ($appRoot && $docRoot && strpos($appRoot, $docRoot) === 0) {
            $base = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
        } else {
            $base = '/detailhub';
        }
        $base = rtrim($base, '/');
    }
    if ($path === '') {
        return $base ?: '/';
    }
    return $base . '/' . ltrim($path, '/');
}

function redirectTo(string $path): void
{
    header('Location: ' . appUrl($path));
    exit;
}

function imageUploadErrorMessage(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image file is too large. Try a smaller file (under 2MB).',
        UPLOAD_ERR_PARTIAL                    => 'Image upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE                    => '',
        default                               => 'Image upload failed. Please try again.',
    };
}

/**
 * Save uploaded product image.
 * Returns path like uploads/file.jpg, or empty string if no file / optional skip.
 * Set $error to a user-facing message when upload was attempted but failed.
 */
function handleImageUpload(?string &$error = null): string
{
    $error = '';

    if (empty($_FILES['product_image']['name'])) {
        return '';
    }

    $errCode = (int) ($_FILES['product_image']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $error = imageUploadErrorMessage($errCode);
        return '';
    }

    $fileTmpPath = $_FILES['product_image']['tmp_name'];
    $fileName    = $_FILES['product_image']['name'];
    $fileExt     = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if (!in_array($fileExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        $error = 'Image must be JPG, PNG, WEBP, or GIF.';
        return '';
    }

    $newFileName = md5(time() . $fileName . random_int(0, 9999)) . '.' . $fileExt;
    $uploadDir   = __DIR__ . '/../uploads/';

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $error = 'Could not create uploads folder. Check folder permissions.';
        return '';
    }

    if (move_uploaded_file($fileTmpPath, $uploadDir . $newFileName)) {
        return 'uploads/' . $newFileName;
    }

    $error = 'Could not save image. Ensure the uploads/ folder is writable.';
    return '';
}
