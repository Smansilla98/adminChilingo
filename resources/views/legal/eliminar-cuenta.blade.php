<!DOCTYPE html>
<html lang="es">
<head>
    @php($headTitle = 'Eliminar tu cuenta — ITO')
    @include('layouts.partials.head-ito')
    <meta name="description" content="Cómo eliminar tu cuenta de ITO ({{ config('app.name') }}), qué datos se borran y cuáles se conservan.">
    <style>
        :root {
            --ito-orange: #f26422;
            --ito-ink: #151515;
            --ito-muted: #59616b;
            --ito-bg: #f4f5f6;
        }
        body { background: var(--ito-bg); color: var(--ito-ink); }
        .privacy-shell { max-width: 880px; margin: 0 auto; padding: 2rem 1rem 4rem; }
        .privacy-card { background: #fff; border-radius: 1rem; box-shadow: 0 1rem 3rem rgba(21, 21, 21, .08); padding: clamp(1.5rem, 4vw, 3rem); }
        .privacy-brand { color: var(--ito-orange); font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        .privacy-card h1 { margin: .5rem 0 1rem; font-weight: 800; }
        .privacy-card h2 { margin-top: 2rem; font-size: 1.25rem; font-weight: 800; }
        .privacy-card p, .privacy-card li { color: var(--ito-muted); line-height: 1.7; }
        .privacy-card ol li, .privacy-card ul li { margin-bottom: .25rem; }
        .privacy-footer { margin-top: 1.5rem; text-align: center; display: flex; gap: 1.5rem; justify-content: center; flex-wrap: wrap; }
        .privacy-footer a { color: var(--ito-orange); font-weight: 700; text-decoration: none; }
        .solo-lectores { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
    </style>
</head>
<body>
<main class="privacy-shell" id="contenido-principal">
    <article class="privacy-card">
        <div class="privacy-brand">ITO · {{ config('app.name') }}</div>
        <h1>Eliminar tu cuenta</h1>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif

        <p>
            Podés eliminar tu cuenta de la app ITO y de la web en cualquier momento, sin pedírselo a nadie.
            Necesitás tu contraseña actual. Si no podés entrar, más abajo hay un formulario para pedírselo a administración.
        </p>

        <h2>Desde la app</h2>
        <ol>
            <li>Entrá a la app y abrí la pestaña <strong>Yo</strong> (tu perfil).</li>
            <li>Tocá <strong>Eliminar mi cuenta</strong>.</li>
            <li>Escribí tu contraseña y confirmá.</li>
        </ol>
        <p>La sesión se cierra en ese momento y ya no vas a poder entrar con ese usuario.</p>

        <h2>Desde la web</h2>
        <ol>
            <li>Entrá en <a href="{{ route('login') }}">{{ url('/login') }}</a>.</li>
            <li>Abrí <a href="{{ route('mi-clave.edit') }}">Mi contraseña</a> (en el menú de tu cuenta).</li>
            <li>En <strong>Eliminar mi cuenta</strong>, escribí tu contraseña y la palabra ELIMINAR, y confirmá.</li>
        </ol>

        <h2>Qué se elimina</h2>
        <ul>
            <li>Tu usuario, el correo y el teléfono de acceso, y tu contraseña.</li>
            <li>Todas las sesiones abiertas en la web y en la app.</li>
            <li>Los celulares registrados para recibir notificaciones y los avisos internos de tu cuenta.</li>
            <li>Los códigos de recuperación de contraseña y tus preferencias de apariencia.</li>
            <li>El vínculo entre la cuenta y tu ficha: nadie puede volver a entrar con esa cuenta.</li>
        </ul>
        <p>Se hace en el momento. Si más adelante querés volver a usar la app, podés crear una cuenta nueva.</p>

        <h2>Qué se conserva y por qué</h2>
        <p>
            {{ config('app.name') }} es una escuela: algunos registros no dependen de tu cuenta y la escuela tiene
            la obligación de guardarlos. Se conservan, sin la cuenta de acceso:
        </p>
        <ul>
            <li><strong>Registros contables:</strong> pagos, cuotas, comprobantes, becas y facturación (obligaciones contables y fiscales).</li>
            <li><strong>Legajo escolar:</strong> la ficha de la persona o del alumno (incluidos los datos de menores y de sus responsables), asistencias y progreso.</li>
            <li><strong>Registro de seguridad:</strong> la constancia de que la cuenta se eliminó, para poder responder ante un reclamo.</li>
        </ul>
        <p>
            Estos datos se guardan durante los plazos legales que correspondan y solo los ve el personal autorizado.
            Si querés pedir el acceso, la corrección o la supresión de esos datos, escribile a administración con el formulario de abajo.
            Más detalles en la <a href="{{ route('privacy') }}">política de privacidad</a>.
        </p>

        <h2 id="pedido">Si no podés entrar</h2>
        <p>Dejanos tus datos y administración te contacta para confirmar tu identidad y eliminar la cuenta.</p>

        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('cuenta.eliminar.solicitud') }}#pedido" style="max-width: 520px">
            @csrf
            <div class="solo-lectores" aria-hidden="true">
                <label for="website">No completes este campo</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>
            <div class="mb-3">
                <label class="form-label" for="nombre">Nombre y apellido</label>
                <input type="text" class="form-control @error('nombre') is-invalid @enderror" id="nombre" name="nombre" value="{{ old('nombre') }}" maxlength="120" required autocomplete="name">
            </div>
            <div class="mb-3">
                <label class="form-label" for="dni">DNI <span class="text-muted">(opcional)</span></label>
                <input type="text" class="form-control @error('dni') is-invalid @enderror" id="dni" name="dni" value="{{ old('dni') }}" maxlength="20" inputmode="numeric">
            </div>
            <div class="mb-3">
                <label class="form-label" for="contacto">Correo o teléfono para contactarte</label>
                <input type="text" class="form-control @error('contacto') is-invalid @enderror" id="contacto" name="contacto" value="{{ old('contacto') }}" maxlength="160" required autocomplete="email">
            </div>
            <div class="mb-3">
                <label class="form-label" for="mensaje">Mensaje <span class="text-muted">(opcional)</span></label>
                <textarea class="form-control" id="mensaje" name="mensaje" rows="3" maxlength="1000">{{ old('mensaje') }}</textarea>
            </div>
            <button type="submit" class="btn btn-primary">Pedir la eliminación</button>
        </form>
    </article>
    <div class="privacy-footer">
        <a href="{{ route('privacy') }}">Política de privacidad</a>
        <a href="{{ route('login') }}">Ir al acceso de ITO</a>
    </div>
</main>
</body>
</html>
