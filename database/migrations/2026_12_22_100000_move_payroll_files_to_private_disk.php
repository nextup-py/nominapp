<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /** Tablas y columnas con archivos de nómina y contratos que estaban en el disco público. */
    private const FILES = [
        'payrolls' => ['pdf_path'],
        'aguinaldos' => ['pdf_path'],
        'disbursement_batches' => ['file_path', 'bank_confirmation_path'],
        'contracts' => ['document_path'],
    ];

    /**
     * Mueve esos archivos del disco público al privado, con la misma ruta relativa.
     *
     * Idempotente: omite lo que ya está en el privado y lo que no existe en el público. Si un archivo no se puede
     * mover queda donde está y la ruta autenticada lo sigue sirviendo.
     */
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        foreach (self::FILES as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)
                    ->whereNotNull($column)
                    ->where($column, '!=', '')
                    ->select(['id', $column])
                    ->orderBy('id')
                    ->each(function ($row) use ($public, $private, $column): void {
                        $path = $row->{$column};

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
        }
    }

    /** No se devuelven los archivos al disco público: no deben quedar accesibles por URL. */
    public function down(): void {}
};
