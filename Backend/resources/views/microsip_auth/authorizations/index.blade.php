@extends('microsip_auth.layout')

@section('title', 'Bitácora de autorizaciones')
@section('breadcrumb', 'Microsip / Bitácora de autorizaciones')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Bitácora de autorizaciones</h4>
    <span class="badge bg-secondary">{{ $solicitudes->total() }} registros</span>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="{{ route('microsip.authorizations.index') }}">
            <div class="row g-2">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Fecha inicial</label>
                    <input type="date" name="desde" class="form-control form-control-sm" value="{{ request('desde') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Fecha final</label>
                    <input type="date" name="hasta" class="form-control form-control-sm" value="{{ request('hasta') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Estatus</label>
                    <select name="estatus" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach($estatuses as $e)
                            <option value="{{ $e }}" {{ request('estatus') === $e ? 'selected' : '' }}>{{ $e }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Equipo</label>
                    <input type="text" name="equipo" class="form-control form-control-sm" value="{{ request('equipo') }}" placeholder="CAJA01">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Usuario Windows</label>
                    <input type="text" name="usuario_windows" class="form-control form-control-sm" value="{{ request('usuario_windows') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Autorizador</label>
                    <select name="authorizer_id" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach($authorizers as $a)
                            <option value="{{ $a->id }}" {{ request('authorizer_id') == $a->id ? 'selected' : '' }}>
                                {{ $a->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="mt-2 d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm">
                    <i class="fa fa-filter me-1"></i> Filtrar
                </button>
                <a href="{{ route('microsip.authorizations.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fa fa-times me-1"></i> Limpiar
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle small">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Fecha solicitud</th>
                    <th>Usuario Windows</th>
                    <th>Equipo</th>
                    <th>Comentario</th>
                    <th>Estatus</th>
                    <th>Autorizador</th>
                    <th>Fecha respuesta</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($solicitudes as $s)
                <tr>
                    <td class="text-muted">{{ $s->id }}</td>
                    <td>{{ $s->fecha_solicitud->format('d/m/Y H:i') }}</td>
                    <td>{{ $s->usuario_windows }}</td>
                    <td><code>{{ $s->equipo }}</code></td>
                    <td>{{ Str::limit($s->comentario, 35) }}</td>
                    <td>
                        <span class="badge badge-{{ $s->estatus }}">{{ $s->estatus }}</span>
                    </td>
                    <td>{{ $s->authorizer?->nombre ?? '—' }}</td>
                    <td>{{ $s->fecha_respuesta?->format('d/m/Y H:i') ?? '—' }}</td>
                    <td>
                        <a href="{{ route('microsip.authorizations.show', $s) }}"
                           class="btn btn-outline-secondary btn-sm" title="Ver detalle">
                            <i class="fa fa-eye"></i>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        <i class="fa fa-inbox me-2"></i>No hay solicitudes con los filtros aplicados.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($solicitudes->hasPages())
    <div class="card-footer bg-white border-top-0">
        {{ $solicitudes->links() }}
    </div>
    @endif
</div>
@endsection
