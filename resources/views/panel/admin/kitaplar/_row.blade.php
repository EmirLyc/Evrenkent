{{-- Kitaplar listesinde bir kitap: $layout 'table' (masaüstü satırı) ya da 'card' (telefon kartı). --}}
@php
    $S = \App\Enums\ContentStatus::class;
    $fmt = fn ($date) => $date ? $date->translatedFormat('j M Y') : null;
    $category = $book->categories->first()?->name;
    $updatedBy = $book->latestReview?->reviewer?->name ?? $book->author?->name;
    $beforeFinal = in_array($book->status, [$S::Gonderildi, $S::Incelemede, $S::RevizyonIstendi], true)
        && $book->review_stage !== \App\Enums\ReviewStage::NihaiOnayda;
    $dates = [
        ['İnceleme Bitişi', $book->editorial_review_due_at, $beforeFinal && $book->editorial_review_due_at?->copy()->endOfDay()->isPast()],
        ['Yayına Hazır', $book->ready_due_at, $book->status !== $S::Onaylandi && $book->status !== $S::Yayinda && $book->ready_due_at?->copy()->endOfDay()->isPast()],
        ['Yayın Tarihi', $book->scheduled_publish_at, false],
    ];
    $payload = [
        'id' => $book->id,
        'title' => $book->title,
        'author' => $book->author?->name,
        'authorId' => $book->author_id,
        'category' => $category,
        'cover' => $book->cover_image ? \Illuminate\Support\Facades\Storage::disk(config('filesystems.covers_disk'))->url($book->cover_image) : null,
        'assigneeId' => $book->assignee_id,
        'assignee' => $book->assignee?->name,
        'assigneeRole' => $book->assignee?->primaryRoleLabel(),
        'assignUrl' => route('panel.adminpanel.kitaplar.sorumlu', $book),
        'planUrl' => route('panel.adminpanel.kitaplar.yayin-plani', $book),
        'returnUrl' => route('panel.adminpanel.kitaplar.geri-gonder', $book),
        'reviewDue' => $book->editorial_review_due_at?->format('Y-m-d'),
        'readyDue' => $book->ready_due_at?->format('Y-m-d'),
        'publishAt' => $book->scheduled_publish_at?->format('Y-m-d'),
    ];
    $badge = '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset whitespace-nowrap '.$book->editorialBadgeClasses().'">'.e($book->editorialLabel()).'</span>';
@endphp

@if ($layout === 'table')
    <tr class="hover:bg-slate-50/60 transition-colors align-middle" data-book-row="{{ $book->id }}">
        <td class="px-4 py-3">
            <div class="flex items-center gap-3 min-w-[11rem] max-w-[15rem]">
                <x-book-cover :book="$book" class="w-10 aspect-[3/4] rounded shrink-0" icon-class="w-4 h-4" />
                <div class="min-w-0">
                    <div class="font-medium text-slate-900 leading-snug line-clamp-2">{{ $book->title }}</div>
                    @if ($book->subtitle)
                        <div class="hidden 2xl:block text-xs text-slate-400 truncate">{{ $book->subtitle }}</div>
                    @endif
                    {{-- Dar masaüstünde kategori sütunu gizli; kitap hücresinde. --}}
                    @if ($category) <div class="2xl:hidden text-xs text-slate-500 truncate">{{ $category }}</div> @endif
                </div>
            </div>
        </td>
        <td class="px-3 py-3 text-slate-600 whitespace-nowrap">{{ $book->author?->name }}</td>
        <td class="hidden 2xl:table-cell px-3 py-3 text-slate-600 whitespace-nowrap">{{ $category ?? '—' }}</td>
        <td class="px-3 py-3">{!! $badge !!}</td>
        <td class="px-3 py-3 whitespace-nowrap">
            @if ($book->assignee)
                <span class="inline-flex items-center gap-2"><x-avatar :name="$book->assignee->name" :id="$book->assignee->id" class="!w-7 !h-7 !text-[10px]" /> <span class="text-slate-700">{{ $book->assignee->name }}</span></span>
            @else
                <span class="text-slate-400">Atanmadı</span>
            @endif
        </td>
        @foreach ($dates as $i => [$label, $date, $late])
            <td @class(['px-2.5 py-3 whitespace-nowrap tabular-nums text-[13px]', 'border-l border-slate-100' => $i === 0, 'border-r border-slate-100' => $i === 2,
                'text-red-600 font-medium' => $late, 'text-emerald-700' => $i === 2 && $date, 'text-slate-600' => ! $late && ! ($i === 2 && $date)])
                @if ($late) title="Tarih geçti" @endif>{{ $fmt($date) ?? '–' }}</td>
        @endforeach
        <td class="hidden 2xl:table-cell px-3 py-3 whitespace-nowrap">
            <div class="text-slate-700 tabular-nums">{{ $fmt($book->updated_at) }}</div>
            <div class="text-xs text-slate-400">{{ $updatedBy }}</div>
        </td>
        <td class="px-4 py-3">
            <div class="flex items-center justify-end gap-2">
                <a href="{{ route('kitaplar.oku', $book) }}" class="inline-flex items-center rounded-md bg-sky-50 px-3 py-1.5 text-xs font-medium text-sky-800 ring-1 ring-inset ring-sky-200 hover:bg-sky-100">Görüntüle</a>
                @include('panel.admin.kitaplar._actions', ['book' => $book, 'payload' => $payload])
            </div>
        </td>
    </tr>
@else
    <li class="p-4" data-book-card="{{ $book->id }}">
        <div class="flex gap-3 min-w-0">
            <x-book-cover :book="$book" class="w-14 aspect-[3/4] rounded shrink-0" icon-class="w-5 h-5" />
            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-medium text-slate-900 leading-snug">{{ $book->title }}</div>
                        <div class="text-xs text-slate-500 mt-0.5">{{ $book->author?->name }}@if ($category) · {{ $category }}@endif</div>
                    </div>
                    @include('panel.admin.kitaplar._actions', ['book' => $book, 'payload' => $payload])
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 mt-2 text-xs">
                    {!! $badge !!}
                    @if ($book->assignee)
                        <span class="inline-flex items-center gap-1.5 text-slate-600"><x-avatar :name="$book->assignee->name" :id="$book->assignee->id" class="!w-5 !h-5 !text-[9px]" /> {{ $book->assignee->name }}</span>
                    @else
                        <span class="text-slate-400">Sorumlu atanmadı</span>
                    @endif
                </div>
            </div>
        </div>
        <dl class="grid grid-cols-3 gap-2 mt-3 text-xs">
            @foreach ($dates as [$label, $date, $late])
                <div class="min-w-0 rounded-md bg-slate-50 px-2 py-1.5">
                    <dt class="text-slate-400 truncate">{{ $label }}</dt>
                    <dd @class(['tabular-nums truncate', 'text-red-600 font-medium' => $late, 'text-slate-700' => ! $late])>{{ $fmt($date) ?? '–' }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="flex items-center justify-between gap-3 mt-3">
            <span class="text-xs text-slate-400 truncate">{{ $fmt($book->updated_at) }} · {{ $updatedBy }}</span>
            <a href="{{ route('kitaplar.oku', $book) }}" class="shrink-0 inline-flex items-center rounded-md bg-sky-50 px-3 py-1.5 text-xs font-medium text-sky-800 ring-1 ring-inset ring-sky-200">Görüntüle</a>
        </div>
    </li>
@endif
