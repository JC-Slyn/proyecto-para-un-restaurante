@props(['group', 'title', 'action', 'editing' => false, 'canEdit' => true, 'listLabel' => 'Ver listado'])

<header class="module-heading module-intro mb-4">
    <div>
        <span class="eyebrow">{{ $group }}</span>
        <h2>{{ $title }}</h2>
        <p class="text-secondary mb-0">{{ $slot }}</p>
    </div>
    <nav class="module-heading-actions" aria-label="Acciones de {{ $title }}">
        @if ($canEdit)
            <a class="workspace-primary-link" data-open-editor aria-controls="registro"
                href="{{ request()->fullUrlWithQuery(['nuevo' => 1]) }}#registro">
                <x-icon :name="$editing ? 'editar' : 'mas'" :size="18" />
                {{ $editing ? 'Continuar edición' : $action }}
            </a>
        @endif
        <a class="module-list-link" href="#listado">{{ $listLabel }} <span aria-hidden="true">↓</span></a>
    </nav>
</header>
