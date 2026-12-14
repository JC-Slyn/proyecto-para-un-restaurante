{{-- EDITOR REUTILIZABLE — apertura del formulario, indicaciones y contenido. --}}

@props(['title', 'open' => false])

<details
    class="workspace-editor"
    id="registro"
    @if ($open || $errors->any() || request()->boolean('nuevo')) open @endif
>
    <summary>
        <span class="editor-title">{{ $title }}</span>
        <span class="editor-open-hint">Abrir formulario <span aria-hidden="true">＋</span>
        </span>
        <span class="editor-close-hint">Ocultar formulario <span aria-hidden="true">−</span>
        </span>
    </summary>
    <p class="editor-guidance">Los campos con * son obligatorios.</p>
    @if ($errors->any())
        <div class="editor-errors" role="alert">
            <strong>No se pudo guardar. Revisa los siguientes datos:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    {{ $slot }}
</details>
