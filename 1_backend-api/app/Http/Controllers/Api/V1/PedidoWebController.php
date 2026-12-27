<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Oferta;
use App\Models\PedidoWeb;
use App\Models\Producto;
use App\Models\UnidadNegocio;
use App\Services\PedidoWebService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PedidoWebController extends Controller
{
    public function __construct(private readonly PedidoWebService $pedidoService) {}

    public function catalogoPublico(Request $request): JsonResponse
    {
        $hoy = now()->toDateString();

        $query = Producto::with(['categoria.unidadNegocio', 'presentaciones', 'ofertasVigentes'])
            ->where('activo', true)
            ->where('visible_web', true);

        $unidad = trim((string) $request->query('unidad', 'Todos'));
        if ($unidad !== '' && strcasecmp($unidad, 'Todos') !== 0) {
            if (strcasecmp($unidad, 'Ofertas') === 0) {
                $query->whereHas('ofertasVigentes');
            } else {
                $query->whereHas('categoria.unidadNegocio', fn ($q) => $q->where('nombre', $unidad));
            }
        }

        $categoria = trim((string) $request->query('categoria', 'Todas'));
        if ($categoria !== '' && strcasecmp($categoria, 'Todas') !== 0) {
            $query->whereHas('categoria', fn ($q) => $q->where('nombre', $categoria));
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'LIKE', "%{$search}%")
                  ->orWhereHas('categoria', fn ($cq) => $cq->where('nombre', 'LIKE', "%{$search}%"));
            });
        }

        $sort = $request->query('sort', 'relevancia');
        if ($sort === 'precio_asc') {
            $query->orderBy('precio_venta', 'asc')->orderBy('nombre', 'asc');
        } elseif ($sort === 'precio_desc') {
            $query->orderBy('precio_venta', 'desc')->orderBy('nombre', 'asc');
        } else {
            $query->orderBy('nombre', 'asc');
        }

        $perPage = max(1, min((int) $request->query('per_page', 24), 100));
        $paginator = $query->paginate($perPage);

        $includeMetaLists = $request->boolean('incluir_filtros', true);

        $ofertas = $includeMetaLists
            ? Oferta::with('producto.categoria.unidadNegocio')
                ->where('activo', true)
                ->whereDate('fecha_inicio', '<=', $hoy)
                ->whereDate('fecha_fin', '>=', $hoy)
                ->whereHas('producto', fn ($q) => $q->where('activo', true)->where('visible_web', true))
                ->limit(24)
                ->get()
            : [];

        $unidades = $includeMetaLists ? UnidadNegocio::where('activo', true)->orderBy('id')->get() : [];

        $catQuery = Categoria::with('unidadNegocio')->where('activo', true)->orderBy('nombre');
        if ($unidad !== '' && strcasecmp($unidad, 'Todos') !== 0 && strcasecmp($unidad, 'Ofertas') !== 0) {
            $catQuery->whereHas('unidadNegocio', fn ($q) => $q->where('nombre', $unidad));
        }
        $categorias = $includeMetaLists ? $catQuery->get() : [];

        return response()->json([
            'ok' => true,
            'unidades' => $unidades,
            'categorias' => $categorias,
            'ofertas' => $ofertas,
            'productos' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function crearPedido(Request $request): JsonResponse
    {
        $cfg = ConfiguracionController::getConfigData();
        if (empty($cfg['pedidos_web_habilitados'])) {
            return response()->json([
                'ok' => false,
                'error' => $cfg['mensaje_pedidos_deshabilitados'] ?? 'Los pedidos y envíos no están disponibles en estos momentos.',
            ], 403);
        }
        if ($request->input('modalidad_entrega') === 'ENTREGA_LOCAL' && empty($cfg['envios_domicilio_habilitados'])) {
            return response()->json([
                'ok' => false,
                'error' => $cfg['mensaje_envios_deshabilitados'] ?? 'El envío a domicilio no está disponible en estos momentos. Solo recojo en tienda.',
            ], 403);
        }

        $data = $request->validate([
            'cliente_nombre' => 'required|string|min:2|max:120',
            'cliente_telefono' => 'required|string|min:6|max:20',
            'cliente_direccion' => 'nullable|string|max:200',
            'modalidad_entrega' => 'required|in:RECOJO_TIENDA,ENTREGA_LOCAL',
            'metodo_pago_previsto' => 'required|in:AL_RECOGER,YAPE_CASA',
            'items' => 'required|array|min:1',
            'items.*.id_producto' => 'required|integer|exists:productos,id',
            'items.*.id_presentacion' => 'nullable|integer|exists:producto_presentaciones,id',
            'items.*.cantidad' => 'required|numeric|gt:0',
        ]);

        $pedido = $this->pedidoService->crearPedido($data);

        return response()->json([
            'ok' => true,
            'id' => $pedido->id,
            'codigo_pedido' => $pedido->codigo_pedido,
            'estado' => $pedido->estado,
            'total' => (float) $pedido->total,
            'pedido' => $pedido,
        ], 201);
    }

    public function consultarPedido(string $codigo): JsonResponse
    {
        $pedido = PedidoWeb::with(['detalles.producto', 'detalles.presentacion'])
            ->where('codigo_pedido', $codigo)
            ->first();

        if (!$pedido) {
            return response()->json(['ok' => false, 'error' => 'Pedido no encontrado.'], 404);
        }

        return response()->json(['ok' => true, 'data' => $pedido]);
    }

    public function bandejaCaja(): JsonResponse
    {
        $pedidos = PedidoWeb::with(['detalles.producto', 'detalles.presentacion', 'verificador'])
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json(['ok' => true, 'data' => $pedidos]);
    }

    public function entregarPedido(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'pago_verificado' => 'required|boolean',
            'metodo_pago_real' => 'nullable|in:Efectivo,Yape,Plin',
        ]);

        $res = $this->pedidoService->entregarPedido($id, $data, $request->user()->id);
        return response()->json($res['body'], $res['status']);
    }
}
