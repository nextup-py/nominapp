<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Mueve los documentos de soporte de licencias del disco público al privado, con la misma ruta relativa.
     *
     * Idempotente: omite lo que ya está en el disco privado y lo que no existe en el público. Si un archivo no se
     * puede mover queda donde está y la ruta autenticada lo sigue sirviendo.
     */
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table('employee_leaves')
            ->whereNotNull('document_path')
            ->select(['id', 'document_path'])
            ->orderBy('id')
            ->each(function ($leave) use ($public, $private): void {
                $path = $leave->document_path;

                if ($private->exists($path) || ! $public->exists($path)) {
                    return;
                }

                $stream = $public->readStream($path);

                if (! $stream) {
                    return;
                }

                $private->writeStream($path, $stream);

                if (is_resource($stream)) {
                    fclose($stream);
                }

                if ($private->exists($path)) {
                    $public->delete($path);
                }
            });
    }

    /**
     * No se devuelven los archivos al disco público: el documento no debe quedar accesible por URL.
     */
    public function down(): void {}
};
