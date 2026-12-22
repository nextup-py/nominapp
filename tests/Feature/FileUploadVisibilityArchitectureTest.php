<?php

/**
 * Filament solo genera un enlace de vista previa/descarga firmado (temporaryUrl) para un
 * FileUpload cuando declara ->visibility('private'); si no, usa Storage::url(), que el disco
 * `local` rechaza sin firma (storage.local exige firma salvo visibility público, ver
 * vendor/laravel/framework .../FilesystemServiceProvider.php y ServeFile::hasValidSignature()).
 * Cualquier disco que no sea el literal 'public' se trata como privado: si un FileUpload no
 * declara ->disk(), Filament usa el disco público por defecto de este proyecto (sin
 * config/filament.php propio ni FILAMENT_FILESYSTEM_DISK) y no necesita visibility('private').
 */

/**
 * Bloques `FileUpload::make(...)` del código fuente, con el texto que sigue a cada uno
 * (hasta el próximo FileUpload::make o un límite razonable) para inspeccionar su configuración.
 *
 * @return array<int, array{file: string, line: int, block: string}>
 */
function findFileUploadBlocks(string $source, string $file): array
{
    $blocks = [];

    if (! preg_match_all('/FileUpload::make\(/', $source, $matches, PREG_OFFSET_CAPTURE)) {
        return $blocks;
    }

    $offsets = array_map(fn ($m) => $m[1], $matches[0]);

    foreach ($offsets as $index => $offset) {
        $end = $offsets[$index + 1] ?? min($offset + 1500, strlen($source));
        $block = substr($source, $offset, $end - $offset);
        $line = substr_count(substr($source, 0, $offset), "\n") + 1;

        $blocks[] = ['file' => $file, 'line' => $line, 'block' => $block];
    }

    return $blocks;
}

/** Decide si el disco declarado en el bloque es privado (cualquier cosa que no sea el literal 'public', o ausencia de ->disk()). */
function fileUploadDiskIsPrivate(string $block): bool
{
    if (! preg_match('/->disk\(\s*([^)]*?)\s*\)/s', $block, $diskMatch)) {
        return false; // sin ->disk(): usa el disco público por defecto del proyecto.
    }

    return trim($diskMatch[1], " \t\n\r'\"") !== 'public';
}

function fileUploadDeclaresPrivateVisibility(string $block): bool
{
    return (bool) preg_match('/->visibility\(\s*[\'"]private[\'"]\s*\)/', $block);
}

it('todo FileUpload en disco privado declara visibility(\'private\') en un ejemplo', function () {
    $privateSinVisibility = "FileUpload::make('x')->disk('local')->directory('d'),";
    $privateConVisibility = "FileUpload::make('x')->disk('local')->visibility('private')->directory('d'),";
    $publico = "FileUpload::make('x')->disk('public')->directory('d'),";
    $sinDisk = "FileUpload::make('x')->directory('d'),";

    expect(fileUploadDiskIsPrivate($privateSinVisibility))->toBeTrue()
        ->and(fileUploadDeclaresPrivateVisibility($privateSinVisibility))->toBeFalse()
        ->and(fileUploadDiskIsPrivate($privateConVisibility))->toBeTrue()
        ->and(fileUploadDeclaresPrivateVisibility($privateConVisibility))->toBeTrue()
        ->and(fileUploadDiskIsPrivate($publico))->toBeFalse()
        ->and(fileUploadDiskIsPrivate($sinDisk))->toBeFalse();
});

it('todo FileUpload::make() en app/ con disco privado declara visibility(\'private\')', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = str_replace($root.'/', '', str_replace('\\', '/', $file->getPathname()));
        $source = file_get_contents($file->getPathname());

        foreach (findFileUploadBlocks($source, $relative) as $upload) {
            if (fileUploadDiskIsPrivate($upload['block']) && ! fileUploadDeclaresPrivateVisibility($upload['block'])) {
                $violations[] = "{$upload['file']}:{$upload['line']}";
            }
        }
    }

    expect($violations)->toBe([], "FileUpload en disco privado sin visibility('private') (el enlace del panel no abrirá): ".implode(', ', $violations));
});
