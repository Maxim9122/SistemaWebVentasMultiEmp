<?php

namespace App\Http\Controllers;

use App\Models\ImportacionVenta;
use App\Models\Pedido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ImportacionVentaController extends Controller
{
    public function index(Request $request): View
    {
        $importaciones = ImportacionVenta::query()
            ->where('empresa_id', $request->user()->empresa_id)
            ->with('usuario')
            ->orderByDesc('created_at')
            ->get();

        return view('ventas.importaciones.index', ['importaciones' => $importaciones]);
    }

    /**
     * A diferencia de ImportacionProductoController/ImportacionClienteController,
     * acá nunca hay "actualizados" que restaurar — cada venta importada
     * siempre creó un Pedido nuevo, así que deshacer es simplemente borrarlos
     * (los PedidoItem se van en cascada por FK). Los Cliente creados durante
     * la importación NO se borran — ver comentario en el plan: si ya se
     * usaron para algo más después, borrarlos rompería esa referencia.
     */
    public function deshacer(Request $request, ImportacionVenta $importacion): RedirectResponse
    {
        $this->autorizar($request, $importacion);

        if ($importacion->fueRevertida()) {
            return back()->withErrors(['importacion' => 'Esta importación ya fue revertida.']);
        }

        DB::transaction(function () use ($importacion) {
            foreach ($importacion->cambios as $cambio) {
                Pedido::where('id', $cambio->pedido_id)->delete();
            }

            $importacion->update(['revertida_at' => now()]);
        });

        return redirect()->route('ventas.importaciones.index')
            ->with('status', 'Importación revertida. Los clientes creados durante la importación no se eliminaron.');
    }

    private function autorizar(Request $request, ImportacionVenta $importacion): void
    {
        if ($importacion->empresa_id !== $request->user()->empresa_id) {
            abort(404);
        }
    }
}
