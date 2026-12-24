<?php

use App\Support\PrivateStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Mueve las fotos de captura facial del disco público al privado, con la misma ruta relativa.
     *
     * Idempotente: una fila cuyo archivo ya está en el privado se revisa igual en el público, por si quedó
     * una copia vieja sin borrar. También recorre `face-snapshots/` en el disco público buscando archivos sin
     * fila en `face_enrollments` (huérfanos: quedaban al eliminar un registro facial antes de que el modelo
     * borrara el archivo en el evento `deleted`).
     */
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk(PrivateStorage::PRIVATE);

        $moved = 0;
        $alreadyPrivate = 0;
        $skipped = 0;
        $failed = 0;

        $movePath = function (string $path) use ($public, $private, &$moved, &$alreadyPrivate, &$skipped, &$failed): void {
            $inPrivate = $private->exists($path);
            $inPublic = $public->exists($path);

            if (! $inPrivate && ! $inPublic) {
                $skipped++;

                return;
            }

            if ($inPrivate) {
                if ($inPublic) {
                    $public->delete($path);
                }
                $alreadyPrivate++;

                return;
            }

            $stream = $public->readStream($path);

            if (! $stream) {
                $failed++;
                Log::warning("No se pudo leer la foto facial para moverla al disco privado: {$path}");

                return;
            }

            $private->writeStream($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $private->exists($path)) {
                $failed++;
                Log::warning("La foto facial no quedó en el disco privado tras copiarla: {$path}");

                return;
            }

            $public->delete($path);
            $moved++;
        };

        $knownPaths = [];

        DB::table('face_enrollments')
            ->whereNotNull('snapshot_path')
            ->select(['snapshot_path'])
            ->orderBy('id')
            ->each(function ($row) use ($movePath, &$knownPaths): void {
                $knownPaths[$row->snapshot_path] = true;
                $movePath($row->snapshot_path);
            });

        foreach ($public->allFiles('face-snapshots') as $path) {
            if (! isset($knownPaths[$path])) {
                $movePath($path);
            }
        }

        Log::warning("Migración de fotos faciales al disco privado: {$moved} movidas, {$alreadyPrivate} ya privadas, {$skipped} omitidas (sin archivo), {$failed} fallidas.");
    }

    /**
     * No se devuelven los archivos al disco público: la foto no debe quedar accesible por URL.
     */
    public function down(): void {}
};
