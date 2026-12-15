<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Administración de bonos de descuento. */
class CouponAdminController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $bonos = Coupon::withCount([
            'orders as usos_count' => fn ($o) => $o->where('status', 'paid'),
            'users',
        ])
            ->withSum(['orders as descontado' => fn ($o) => $o->where('status', 'paid')], 'discount_amount')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('code', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%")))
            ->latest()->paginate(30)->withQueryString();

        $pagados = Order::where('status', 'paid')->whereNotNull('coupon_id');

        return view('admin.coupons.index', [
            'bonos'   => $bonos,
            'q'       => $q,
            'resumen' => [
                'activos'    => Coupon::where('active', true)->count(),
                'usos'       => (clone $pagados)->count(),
                'descontado' => (float) (clone $pagados)->sum('discount_amount'),
                'vendido'    => (float) (clone $pagados)->sum('total'),
            ],
        ]);
    }

    public function create()
    {
        return view('admin.coupons.form', [
            'bono'     => new Coupon(['type' => 'porcentaje', 'applies_to' => 'todo', 'audience' => 'publico', 'max_uses_per_user' => 1, 'active' => true]),
            'clientes' => collect(),
            'pedidos'  => collect(),
            'sugerido' => Coupon::generarCodigo(),
        ]);
    }

    public function store(Request $request)
    {
        [$datos, $usuarios] = $this->validar($request);
        $bono = Coupon::create($datos);
        $bono->users()->sync($bono->audience === 'especificos' ? $usuarios : []);

        return redirect()->route('admin.coupons')->with('status', "Bono {$bono->code} creado.");
    }

    public function edit(Coupon $coupon)
    {
        return view('admin.coupons.form', [
            'bono'     => $coupon,
            'clientes' => $coupon->users()->orderBy('name')->get(['users.id', 'name', 'email']),
            'pedidos'  => $coupon->orders()->where('status', 'paid')->with('user')->latest('paid_at')->take(50)->get(),
            'sugerido' => $coupon->code,
        ]);
    }

    public function update(Request $request, Coupon $coupon)
    {
        [$datos, $usuarios] = $this->validar($request, $coupon);
        $coupon->update($datos);
        $coupon->users()->sync($coupon->audience === 'especificos' ? $usuarios : []);

        return redirect()->route('admin.coupons')->with('status', "Bono {$coupon->code} actualizado.");
    }

    public function toggle(Coupon $coupon)
    {
        $coupon->update(['active' => ! $coupon->active]);

        return back()->with('status', "Bono {$coupon->code} " . ($coupon->active ? 'activado' : 'desactivado') . '.');
    }

    public function destroy(Coupon $coupon)
    {
        $codigo = $coupon->code;
        $coupon->delete();   // los pedidos conservan el código y el descuento aplicado

        return redirect()->route('admin.coupons')->with('status', "Bono {$codigo} eliminado.");
    }

    /** Buscador de clientes para asignar bonos (nombre o correo). */
    public function clientes(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        return User::where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
            ->orderBy('name')->take(12)->get(['id', 'name', 'email']);
    }

    /** @return array{0: array, 1: array<int, int>} */
    private function validar(Request $request, ?Coupon $coupon = null): array
    {
        $request->merge([
            'code' => Coupon::normalizar($request->input('code')) ?: Coupon::generarCodigo(),
        ]);

        $data = $request->validate([
            'code'              => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'description'       => ['nullable', 'string', 'max:255'],
            'type'              => ['required', Rule::in(array_keys(Coupon::TIPOS))],
            'value'             => ['required', 'numeric', 'min:0', 'max:100000'],
            'applies_to'        => ['required', Rule::in(array_keys(Coupon::APLICA))],
            'audience'          => ['required', Rule::in(array_keys(Coupon::AUDIENCIA))],
            'users'             => ['nullable', 'array'],
            'users.*'           => ['integer', 'exists:users,id'],
            'min_amount'        => ['nullable', 'numeric', 'min:0'],
            'max_uses'          => ['nullable', 'integer', 'min:1'],
            'max_uses_per_user' => ['nullable', 'integer', 'min:1'],
            'starts_at'         => ['nullable', 'date'],
            'expires_at'        => ['nullable', 'date', 'after_or_equal:starts_at'],
        ], [
            'code.regex'              => 'El código solo puede tener letras, números, guiones y guion bajo (sin espacios ni tildes).',
            'code.unique'             => 'Ya existe un bono con ese código.',
            'value.required'          => 'Indica el valor del descuento.',
            'expires_at.after_or_equal' => 'La fecha de vencimiento debe ser posterior a la de inicio.',
        ]);

        if ($data['type'] === 'porcentaje' && ((float) $data['value'] <= 0 || (float) $data['value'] > 100)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'El porcentaje debe estar entre 1 y 100.']);
        }
        if ($data['type'] === 'monto' && (float) $data['value'] <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'El monto de descuento debe ser mayor que 0.']);
        }
        $usuarios = array_values(array_unique(array_map('intval', $data['users'] ?? [])));
        if ($data['audience'] === 'especificos' && ! $usuarios) {
            throw \Illuminate\Validation\ValidationException::withMessages(['users' => 'Elige al menos un cliente para este bono.']);
        }

        unset($data['users']);
        $data['active'] = $request->boolean('active');
        // Fechas: el bono empieza al inicio del día y vence al final del día elegido.
        $data['starts_at'] = ! empty($data['starts_at']) ? \Illuminate\Support\Carbon::parse($data['starts_at'])->startOfDay() : null;
        $data['expires_at'] = ! empty($data['expires_at']) ? \Illuminate\Support\Carbon::parse($data['expires_at'])->endOfDay() : null;

        return [$data, $usuarios];
    }
}
