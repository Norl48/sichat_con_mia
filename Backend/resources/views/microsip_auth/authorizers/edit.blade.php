@extends('microsip_auth.layout')

@section('title', 'Editar autorizador')
@section('breadcrumb', 'Microsip / Usuarios autorizadores / Editar')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Editar autorizador — <span class="text-muted">{{ $authorizer->nombre }}</span></h4>
    <a href="{{ route('microsip.authorizers.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fa fa-arrow-left me-1"></i> Volver
    </a>
</div>

<div class="card border-0 shadow-sm" style="max-width:600px;">
    <div class="card-body">
        <form method="POST" action="{{ route('microsip.authorizers.update', $authorizer) }}">
            @csrf @method('PUT')

            <div class="mb-3">
                <label class="form-label" for="nombre">Nombre <span class="text-danger">*</span></label>
                <input type="text" id="nombre" name="nombre"
                       class="form-control @error('nombre') is-invalid @enderror"
                       value="{{ old('nombre', $authorizer->nombre) }}" required maxlength="255">
                @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <label class="form-label" for="telefono_whatsapp">Teléfono WhatsApp <span class="text-danger">*</span></label>
                <input type="text" id="telefono_whatsapp" name="telefono_whatsapp"
                       class="form-control @error('telefono_whatsapp') is-invalid @enderror"
                       value="{{ old('telefono_whatsapp', $authorizer->telefono_whatsapp) }}" required maxlength="25"
                       placeholder="526251234567">
                <div class="form-text text-muted">
                    Captura el número con lada, ejemplo: <code>526251234567</code>.
                    Se normaliza automáticamente al guardar.
                </div>
                @error('telefono_whatsapp')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <label class="form-label" for="usuario_microsip">Usuario Microsip <span class="text-danger">*</span></label>
                <input type="text" id="usuario_microsip" name="usuario_microsip"
                       class="form-control @error('usuario_microsip') is-invalid @enderror"
                       value="{{ old('usuario_microsip', $authorizer->usuario_microsip) }}" required maxlength="100">
                @error('usuario_microsip')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <label class="form-label" for="password_microsip">
                    Contraseña Microsip
                </label>
                <input type="password" id="password_microsip" name="password_microsip"
                       class="form-control @error('password_microsip') is-invalid @enderror"
                       autocomplete="new-password" maxlength="255">
                <div class="form-text text-muted">
                    Deja vacío para conservar la contraseña actual. Si capturas una nueva, se cifrará y reemplazará.
                </div>
                @error('password_microsip')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <div class="form-check">
                    <input type="hidden" name="activo" value="0">
                    <input type="checkbox" id="activo" name="activo" value="1" class="form-check-input"
                           {{ old('activo', $authorizer->activo ? '1' : '0') ? 'checked' : '' }}>
                    <label class="form-check-label" for="activo">Activo</label>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label" for="notas">Notas</label>
                <textarea id="notas" name="notas" rows="3"
                          class="form-control @error('notas') is-invalid @enderror"
                          maxlength="1000">{{ old('notas', $authorizer->notas) }}</textarea>
                @error('notas')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-dark">
                    <i class="fa fa-save me-1"></i> Actualizar
                </button>
                <a href="{{ route('microsip.authorizers.index') }}" class="btn btn-outline-secondary">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<div class="mt-4 text-muted small">
    Creado: {{ $authorizer->created_at->format('d/m/Y H:i') }}
    &nbsp;|&nbsp;
    Actualizado: {{ $authorizer->updated_at->format('d/m/Y H:i') }}
</div>
@endsection
