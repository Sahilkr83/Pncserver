<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\TicketMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Upload validation and storage. Storage layout and table are the native ones
 * (storage/app/tickets/uploads + ticket_message_attachments), so the native
 * admin ticket view keeps showing these files.
 */
final class Attachments
{
    /** Never accepted, whatever the admin configures. */
    public const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'pl', 'py', 'rb', 'sh', 'bash',
        'bat', 'cmd', 'com', 'exe', 'msi', 'dll', 'scr', 'cpl', 'lnk', 'jar', 'js', 'mjs', 'vbs', 'ps1', 'hta',
        'html', 'htm', 'xhtml', 'svg', 'xml', 'htaccess', 'cgi', 'asp', 'aspx', 'jsp',
    ];

    private const BLOCKED_MIME = [
        'text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/x-httpd-php', 'text/x-php',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-sharedlib',
        'application/x-sh', 'text/x-shellscript', 'application/javascript', 'text/javascript', 'application/java-archive',
    ];

    private const RASTER = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public static function allowedExtensions(): array
    {
        $configured = array_filter(array_map(
            fn ($e) => strtolower(trim(ltrim(trim($e), '.'))),
            explode(',', (string) Settings::get('allowed_extensions', Settings::DEFAULT_EXTENSIONS))
        ));

        return array_values(array_diff(array_unique($configured), self::BLOCKED_EXTENSIONS));
    }

    public static function maxKb(): int
    {
        return Settings::int('max_file_mb', 10, 1, 100) * 1024;
    }

    public static function maxFiles(): int
    {
        return Settings::int('max_files', 5, 1, 20);
    }

    public static function accept(): string
    {
        return implode(',', array_map(fn ($e) => '.' . $e, self::allowedExtensions()));
    }

    public static function isRasterImage(?string $filename): bool
    {
        return in_array(strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION)), self::RASTER, true);
    }

    /**
     * @return string|null error message, or null when the file is acceptable
     */
    public static function check(UploadedFile $file): ?string
    {
        $name = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === '' || !in_array($extension, self::allowedExtensions(), true)) {
            return "{$name}: file type not allowed.";
        }

        // Double extensions such as shell.php.jpg are refused.
        foreach (explode('.', strtolower($name)) as $part) {
            if (in_array($part, self::BLOCKED_EXTENSIONS, true)) {
                return "{$name}: file name not allowed.";
            }
        }

        if ($file->getSize() > self::maxKb() * 1024) {
            return "{$name}: larger than " . (self::maxKb() / 1024) . ' MB.';
        }

        $mime = (string) $file->getMimeType();
        if (in_array($mime, self::BLOCKED_MIME, true)) {
            return "{$name}: file content not allowed.";
        }

        if (in_array($extension, self::RASTER, true) && !str_starts_with($mime, 'image/')) {
            return "{$name}: not a valid image.";
        }

        if ($extension === 'pdf' && $mime !== 'application/pdf') {
            return "{$name}: not a valid PDF.";
        }

        return null;
    }

    /**
     * Stores the uploads for a message. Returns the names that could not be saved.
     *
     * @param  array<int, UploadedFile>  $files
     * @return list<string>
     */
    public static function store(TicketMessage $message, array $files): array
    {
        $failed = [];

        foreach (array_slice($files, 0, self::maxFiles()) as $file) {
            try {
                if (self::check($file) !== null) {
                    $failed[] = $file->getClientOriginalName();

                    continue;
                }

                $extension = preg_replace('/[^a-z0-9]/', '', strtolower($file->getClientOriginalExtension()));
                $newName = Str::ulid() . '.' . $extension;
                $path = 'tickets/uploads/' . $newName;
                $file->storeAs('tickets/uploads', $newName);

                $message->attachments()->create([
                    'path' => $path,
                    'filename' => self::safeName($file->getClientOriginalName()),
                    'mime_type' => File::mimeType(storage_path('app/' . $path)),
                    'filesize' => File::size(storage_path('app/' . $path)),
                ]);
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $file->getClientOriginalName();
            }
        }

        return $failed;
    }

    public static function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?]+/', '', $name) ?? '';
        $name = trim($name, ". \t");

        return Str::limit($name !== '' ? $name : 'file', 150, '');
    }
}
