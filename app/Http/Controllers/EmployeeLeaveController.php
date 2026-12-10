<?php

namespace App\Http\Controllers;

use App\Models\EmployeeLeave;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Sirve el documento de soporte de una licencia (dato de salud: nunca por URL pública). */
class EmployeeLeaveController extends Controller
{
    /**
     * Muestra el documento desde el disco privado, sin dejarlo en caché.
     * Si el archivo todavía figura en el disco público (migración sin completar) lo sirve igual, pero autenticado.
     */
    public function document(EmployeeLeave $leave): Response
    {
        $path = $leave->document_path;

        abort_unless($path, 404);

        $disk = collect([EmployeeLeave::DOCUMENT_DISK, 'public'])
            ->map(fn (string $name) => Storage::disk($name))
            ->first(fn ($candidate) => $candidate->exists($path));

        abort_unless($disk, 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }
}
