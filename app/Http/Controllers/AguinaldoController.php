<?php

namespace App\Http\Controllers;

use App\Models\Aguinaldo;
use App\Support\PrivateStorage;

class AguinaldoController extends Controller
{
    /**
     * Permite descargar el recibo de aguinaldo en formato PDF. Verifica que el archivo exista antes de intentar descargarlo, y retorna un error 404 si no se encuentra.
     *
     * @return void
     */
    public function download(Aguinaldo $aguinaldo)
    {
        $path = PrivateStorage::path($aguinaldo->pdf_path);

        abort_unless($path, 404, 'El archivo PDF no existe.');

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }
}
