@if (! empty($ficha->alertas))
    <div role="status" class="rounded-xl bg-danger-50 p-4 text-sm text-danger-700 dark:bg-danger-500/10 dark:text-danger-300">
        <strong>Atenção ({{ count($ficha->alertas) }}):</strong>
        <ul class="mt-1 list-disc ps-5">
            @foreach ($ficha->alertas as $alerta)
                <li>{{ $alerta }}</li>
            @endforeach
        </ul>
    </div>
@endif
