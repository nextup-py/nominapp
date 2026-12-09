<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Mueve los comprobantes de entrega del disco público al privado, con la misma ruta relativa.
     *
     * Idempotente: omite lo que ya está en el disco privado y lo que no existe en el público.
     */
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table('advances')
            ->whereNotNull('transfer_receipt_path')
            ->select(['id', 'transfer_receipt_path'])
            ->orderBy('id')
            ->each(function ($advance) use ($public, $private): void {
                $path = $advance->transfer_receipt_path;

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
     * No se devuelven los archivos al disco público: el comprobante no debe quedar accesible por URL.
     */
    public function down(): void {}
};
