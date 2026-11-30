{{--
    Sorumlunun listelerinde bir eser (İnceleme Kuyruğu: $mode = 'kuyruk', Sorumlu Olduğum Eserler:
    'eserlerim'); $layout 'table' (masaüstü satırı) ya da 'card' (telefon kartı).
--}}
@php
    $stage = $book->review_stage;
    $published = $book->status === \App\Enums\ContentStatus::Yayinda;
    $badgeLabel = $published ? 'Yayınlandı' : ($stage?->reviewerLabel() ?? $book->status->label());
    $badgeClasses = $published ? 'bg-slate-100 text-slate-700 ring-slate-300' : ($stage?->reviewerBadgeClasses() ?? $book->status->badgeClasses());
    $badge = '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset whitespace-nowrap '.$badgeClasses.'">'.e($badgeLabel).'</span>';
    $deadline = $book->editorialDeadline();
    $near = $book->isDeadlineNear();
    $overdue = $near && $book->isDeadlineOverdue();
    $days = $deadline ? (int) now()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false) : null;
    $last = $book->latestReview;
    $type = $book->isDictionary() ? 'Sözlük' : 'Kitap';
    $url = route('panel.yayinisleri.eser', $book);
    $button = $mode === 'kuyruk' ? 'İncele' : 'Görüntüle';
@endphp

@if ($layout === 'table')
    <tr class="hover:bg-slate-50/60 transition-colors" data-work-row="{{ $book->id }}">
        <td class="px-4 py-3">
            <a href="{{ $url }}" class="flex items-center gap-3 min-w-[12rem] max-w-[18rem]">
                <x-book-cover :book="$book" class="w-10 aspect-[3/4] rounded shrink-0" icon-class="w-4 h-4" />
                <span class="min-w-0">
                    <span class="block font-medium text-slate-900 leading-snug line-clamp-2">{{ $book->title }}</span>
                    @if ($book->subtitle) <span class="block text-xs text-slate-400 truncate">{{ $book->subtitle }}</span> @endif
                </span>
            </a>
        </td>
        <td class="px-3 py-3 text-slate-600">{{ $type }}</td>
        <td class="px-3 py-3 text-slate-600 whitespace-nowrap">{{ $book->author?->name }}</td>
        @if ($mode === 'eserlerim')
            <td class="px-3 py-3">{!! $badge !!}</td>
        @endif
        <td class="px-3 py-3 whitespace-nowrap">
            @if ($last)
                <div class="text-slate-700">{{ $last->lastActionLabel() }}</div>
                <div class="text-xs text-slate-400 tabular-nums">{{ $last->created_at->translatedFormat('j M Y, H:i') }}</div>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
        @if ($mode === 'kuyruk')
            <td class="px-3 py-3 whitespace-nowrap">
                @if ($deadline)
                    <div @class(['tabular-nums', 'text-red-600 font-medium' => $near, 'text-slate-700' => ! $near])>{{ $deadline->translatedFormat('j M Y') }}</div>
                    @if ($near)
                        <div class="text-xs text-red-600">{{ $overdue ? abs($days).' gün gecikti' : ($days === 0 ? 'Bugün' : $days.' gün kaldı') }}</div>
                    @endif
                @else
                    <span class="text-slate-400">—</span>
                @endif
            </td>
            <td class="px-3 py-3">{!! $badge !!}</td>
        @else
            <td class="px-3 py-3 whitespace-nowrap text-slate-700 tabular-nums">{{ $book->assigned_at?->translatedFormat('j M Y') ?? '—' }}</td>
        @endif
        <td class="px-4 py-3 text-right">
            <a href="{{ $url }}" class="btn-dark btn-sm">{{ $button }}</a>
        </td>
    </tr>
@else
    <li class="p-4" data-work-card="{{ $book->id }}">
        <div class="flex gap-3 min-w-0">
            <x-book-cover :book="$book" class="w-12 aspect-[3/4] rounded shrink-0" icon-class="w-4 h-4" />
            <div class="min-w-0 flex-1">
                <div class="font-medium text-slate-900 leading-snug">{{ $book->title }}</div>
                <div class="text-xs text-slate-500 mt-0.5">{{ $type }} · {{ $book->author?->name }}</div>
                <div class="flex flex-wrap items-center gap-2 mt-2">
                    {!! $badge !!}
                    @if ($mode === 'kuyruk' && $deadline)
                        <span @class(['text-xs tabular-nums', 'text-red-600 font-medium' => $near, 'text-slate-500' => ! $near])>
                            Son tarih: {{ $deadline->translatedFormat('j M Y') }}@if ($near) · {{ $overdue ? abs($days).' gün gecikti' : ($days === 0 ? 'bugün' : $days.' gün kaldı') }}@endif
                        </span>
                    @elseif ($mode === 'eserlerim' && $book->assigned_at)
                        <span class="text-xs text-slate-500">Atanma: {{ $book->assigned_at->translatedFormat('j M Y') }}</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="flex items-center justify-between gap-3 mt-3">
            <span class="text-xs text-slate-400 min-w-0 truncate">
                @if ($last) {{ $last->lastActionLabel() }} · {{ $last->created_at->translatedFormat('j M, H:i') }} @endif
            </span>
            <a href="{{ $url }}" class="btn-dark btn-sm shrink-0">{{ $button }}</a>
        </div>
    </li>
@endif
