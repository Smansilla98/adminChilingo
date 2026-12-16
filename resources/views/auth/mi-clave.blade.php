@extends('layouts.app')

@section('title', 'Mi contraseña')
@section('page-title', 'Mi contraseña')

@section('content')
<x-ito.shell-page title="Mi contraseña" :subtitle="$obligatoria ? 'Entraste con una contraseña provisoria. Elegí la tuya para seguir.' : 'Cambiá la contraseña con la que entrás a la web y a la app.'" :plain="true">
    <form method="POST" action="{{ route('mi-clave.update') }}" style="max-width: 520px">
        @csrf @method('PUT')
        @if($obligatoria)
            <div class="alert alert-info small">Tu usuario es <strong class="ito-mono">{{ auth()->user()->username }}</strong>. No uses tu DNI como contraseña: cualquiera que lo conozca podría entrar.</div>
        @endif
        <x-ito.form-section title="Contraseña" icon="bi-key">
            <div class="mb-3">
                <label class="form-label" for="actual">{{ $obligatoria ? 'Contraseña provisoria' : 'Contraseña actual' }}</label>
                <input type="password" class="form-control @error('actual') is-invalid @enderror" id="actual" name="actual" autocomplete="current-password" required>
                @error('actual')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Contraseña nueva</label>
                <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" autocomplete="new-password" minlength="8" required>
                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Al menos 8 letras o números.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Repetila</label>
                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
            </div>
        </x-ito.form-section>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-primary"><i class="bi bi-check2" aria-hidden="true"></i> Guardar contraseña</button>
            @if($obligatoria)
                <button type="submit" form="salir" class="btn btn-outline-secondary">Salir</button>
            @endif
        </div>
    </form>

    <div class="mt-5" style="max-width: 520px" id="eliminar-cuenta">
        <x-ito.form-section title="Eliminar mi cuenta" icon="bi-person-x">
            <p class="small text-muted">
                Se borran tu usuario, tus datos de acceso, las sesiones abiertas y los celulares que reciben avisos. No vas a poder volver a entrar con este usuario.
                Tu ficha, tus pagos, cuotas y asistencias se conservan porque la escuela tiene que guardarlos.
                <a href="{{ route('cuenta.eliminar.info') }}">Qué se borra y qué se conserva</a>.
            </p>
            @if($ultimoAdmin)
                <div class="alert alert-warning small mb-0" role="status">Sos la única persona que administra el sistema. Antes de eliminar tu cuenta, dale el rol de administración a otra persona.</div>
            @else
                @if($errors->eliminarCuenta->any())
                    <div class="alert alert-danger small" role="alert">
                        <ul class="mb-0">@foreach($errors->eliminarCuenta->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <form method="POST" action="{{ route('cuenta.eliminar') }}" onsubmit="return confirm('¿Eliminar tu cuenta? No se puede deshacer.');">
                    @csrf @method('DELETE')
                    <div class="mb-3">
                        <label class="form-label" for="eliminar_password">Tu contraseña</label>
                        <input type="password" class="form-control @if($errors->eliminarCuenta->has('password')) is-invalid @endif" id="eliminar_password" name="password" autocomplete="current-password" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="eliminar_confirmacion">Escribí ELIMINAR para confirmar</label>
                        <input type="text" class="form-control @if($errors->eliminarCuenta->has('confirmacion')) is-invalid @endif" id="eliminar_confirmacion" name="confirmacion" autocomplete="off" autocapitalize="characters" required>
                    </div>
                    <button class="btn btn-outline-danger"><i class="bi bi-person-x" aria-hidden="true"></i> Eliminar mi cuenta</button>
                </form>
            @endif
        </x-ito.form-section>
    </div>
    @if($obligatoria)
        <form id="salir" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>
    @endif
</x-ito.shell-page>
@endsection
