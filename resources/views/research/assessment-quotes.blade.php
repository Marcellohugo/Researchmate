<details class="mt-3 text-sm">
    <summary class="cursor-pointer font-medium text-accent-content">Bukti yang dirujuk paragraf ({{ count($claim['citations']) }})</summary>
    @forelse($claim['citations'] as $number)
        @if(isset($citations[$number]))
            <blockquote class="rm-inline-evidence">
                <p class="mb-2 text-xs text-muted">{{ $citations[$number]['location'] }}</p>
                {{ $citations[$number]['quote'] }}
                <a class="rm-text-link mt-2" href="{{ route('projects.reviews.show', [$project, $run]) }}#review-evidence-{{ $number }}" target="_blank" rel="noopener">Lihat sumber di draf (tab baru)</a>
            </blockquote>
        @else<p class="mt-2 text-muted">Bukti B{{ $number }} tidak tersedia di draf.</p>@endif
    @empty<p class="mt-2 text-muted">Paragraf ini tidak merujuk kutipan PDF.</p>@endforelse
</details>
