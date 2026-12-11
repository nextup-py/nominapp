<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Archivos de nómina y contratos (recibos, aguinaldos, lotes bancarios, contratos firmados): se guardan en el disco
 * privado y solo se abren por rutas autenticadas. Los generados antes del cambio siguen en el disco público hasta que
 * la migración los mueve, así que toda lectura busca primero en el privado y cae al público.
 */
class PrivateStorage
{
    /** Disco privado (`storage/app/private`), sin URL pública. */
    public const PRIVATE = 'local';

    /** Disco público anterior: solo lectura de lo que aún no se movió. */
    public const LEGACY = 'public';

    /** Disco donde está el archivo hoy (el privado primero), o null si no existe en ninguno. */
    public static function diskFor(?string $path): ?string
    {
        if (! filled($path)) {
            return null;
        }

        foreach ([self::PRIVATE, self::LEGACY] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    /** El archivo existe en alguno de los dos discos. */
    public static function exists(?string $path): bool
    {
        return self::diskFor($path) !== null;
    }

    /** Contenido del archivo, o null si no existe. */
    public static function get(?string $path): ?string
    {
        $disk = self::diskFor($path);

        return $disk ? Storage::disk($disk)->get($path) : null;
    }

    /** Ruta absoluta en el servidor del archivo, o null si no existe. */
    public static function path(?string $path): ?string
    {
        $disk = self::diskFor($path);

        return $disk ? Storage::disk($disk)->path($path) : null;
    }

    /** Guarda el contenido en el disco privado. */
    public static function put(string $path, string $contents): void
    {
        self::disk()->put($path, $contents);
    }

    /** Borra el archivo de ambos discos (el que tenga). */
    public static function delete(?string $path): void
    {
        if (! filled($path)) {
            return;
        }

        foreach ([self::PRIVATE, self::LEGACY] as $disk) {
            Storage::disk($disk)->delete($path);
        }
    }

    /** Disco privado. */
    public static function disk(): Filesystem
    {
        return Storage::disk(self::PRIVATE);
    }
}
