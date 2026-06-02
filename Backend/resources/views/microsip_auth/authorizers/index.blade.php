@extends('microsip_auth.layout')

@section('title', 'Usuarios autorizadores')
@section('breadcrumb', 'Microsip / Usuarios autorizadores')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Usuarios autorizadores</h4>
    <a href="{{ route('microsip.authorizers.create') }}" class="btn btn-dark btn-sm">
        <i class="fa fa-plus me-1"></i> Nuevo autorizador
    </a>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="GET" action="{{ route('microsip.authorizers.index') }}" class="d-flex gap-2">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Buscar por nombre, usuario o teléfono..." value="{{ request('q') }}" style="max-width:360px;">
            <button type="submit" class="btn btn-outline-secondary btn-sm">
                <i class="fa fa-search"></i>
            </button>
            @if(request('q'))
                <a href="{{ route('microsip.authorizers.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fa fa-times"></i>
                </a>
            @endif
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Teléfono WhatsApp</th>
                    <th>Usuario Microsip</th>
                    <th>Estado</th>
                    <th>Notas</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($authorizers as $authorizer)
                <tr>
                    <td class="text-muted small">{{ $authorizer->id }}</td>
                    <td>{{ $authorizer->nombre }}</td>
                    <td>{{ $authorizer->telefono_whatsapp }}</td>
                    <td><code>{{ $authorizer->usuario_microsip }}</code></td>
                    <td>
                        @if ($authorizer->activo)
                            <span class="badge bg-success">Activo</span>
                        @else
                            <span class="badge bg-secondary">Inactivo</span>
                        @endif
                    </td>
                    <td class="text-muted small">{{ Str::limit($authorizer->notas, 40) }}</td>
                    <td class="text-center">
                        <div class="d-flex justify-content-center gap-1">
                            <a href="{{ route('microsip.authorizers.edit', $authorizer) }}"
                               class="btn btn-outline-primary btn-sm" title="Editar">
                                <i class="fa fa-edit"></i>
                            </a>

                            <form method="POST" action="{{ route('microsip.authorizers.toggle', $authorizer) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-sm {{ $authorizer->activo ? 'btn-outline-warning' : 'btn-outline-success' }}"
                                        title="{{ $authorizer->activo ? 'Desactivar' : 'Activar' }}">
                                    <i class="fa {{ $authorizer->activo ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                                </button>
                            </form>

                            <form method="POST" action="{{ route('microsip.authorizers.destroy', $authorizer) }}"
                                  onsubmit="return confirm('¿Eliminar el autorizador {{ addslashes($authorizer->nombre) }}?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Eliminar">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">
                        <i class="fa fa-user-slash me-2"></i>No hay autorizadores registrados.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($authorizers->hasPages())
    <div class="card-footer bg-white border-top-0">
        {{ $authorizers->links() }}
    </div>
    @endif
</div>
@endsection
