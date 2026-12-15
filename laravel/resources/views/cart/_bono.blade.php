{{-- Bono de descuento dentro del formulario de pago (los botones envían a otra ruta sin validar el resto). --}}
<div class="bono-caja">
    @if ($bono)
        <div class="bono-ok">
            <i class="fas fa-ticket"></i>
            <div>
                <strong>{{ $bono->code }}</strong>
                <span>{{ $bono->resumen() }}</span>
            </div>
            <button type="submit" formaction="{{ route('bono.quitar') }}" formnovalidate class="bono-quitar">{{ __('messages.bono_remove') }}</button>
        </div>
    @else
        <label style="margin-top:0;">{{ __('messages.bono_have') }}</label>
        <div class="bono-fila">
            <input type="text" name="bono" value="{{ old('bono') }}" placeholder="{{ __('messages.bono_placeholder') }}" autocomplete="off" style="text-transform:uppercase;">
            <button type="submit" formaction="{{ route('bono.aplicar') }}" formnovalidate class="btn-sec">{{ __('messages.bono_apply') }}</button>
        </div>
    @endif
    @php $errBono = $errors->first('bono') ?: ($bonoError ?? null); @endphp
    @if ($errBono)
        <p class="bono-error"><i class="fas fa-circle-exclamation"></i> {{ $errBono }}</p>
    @endif
</div>
<style>
.bono-caja{border-top:1px solid #242424;padding:12px 0 4px;margin-top:10px}
.bono-fila{display:flex;gap:8px}
.bono-fila input{flex:1;margin:0}
.bono-fila .btn-sec{white-space:nowrap;background:#242424;border:1px solid #444;color:#fff;border-radius:999px;padding:0 16px;font-weight:700;cursor:pointer}
.bono-ok{display:flex;align-items:center;gap:12px;background:rgba(29,185,84,.1);border:1px dashed #1db954;border-radius:10px;padding:10px 12px}
.bono-ok>i{color:#1db954;font-size:18px}
.bono-ok div{flex:1;display:flex;flex-direction:column;font-size:12px;color:#b3b3b3}
.bono-ok strong{color:#fff;font-size:14px;letter-spacing:.04em}
.bono-quitar{background:none;border:none;color:#e05252;font-weight:700;cursor:pointer;font-size:12px}
.bono-error{color:#e05252;font-size:12px;margin:8px 0 0}
</style>
