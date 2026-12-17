@php
    $original = $record->original_values ?? [];
    $proposed = $record->proposed_values ?? [];
    $keys = array_values(array_unique(array_merge(array_keys($original), array_keys($proposed))));

    $formatValue = function ($val): string {
        if ($val === null || $val === '') {
            return '—';
        }
        if (is_bool($val)) {
            return $val ? 'Yes' : 'No';
        }
        if (is_array($val)) {
            return json_encode($val, JSON_UNESCAPED_SLASHES);
        }
        return (string) $val;
    };
@endphp

<div class="space-y-4">
    <div class="grid grid-cols-2 gap-3 text-sm bg-gray-50 dark:bg-gray-900/50 p-3 rounded-lg border border-gray-200 dark:border-gray-800">
        <div>
            <span class="text-xs text-gray-500 uppercase font-semibold">Target</span>
            <div class="font-medium text-gray-900 dark:text-gray-100">{{ $record->target_label }} ({{ ucfirst($record->action) }})</div>
        </div>
        <div>
            <span class="text-xs text-gray-500 uppercase font-semibold">Requested By</span>
            <div class="font-medium text-gray-900 dark:text-gray-100">{{ $record->requester?->name ?? 'Unknown' }}</div>
        </div>
        @if($record->submission_notes)
            <div class="col-span-2">
                <span class="text-xs text-gray-500 uppercase font-semibold">Submission Notes</span>
                <div class="text-gray-700 dark:text-gray-300">{{ $record->submission_notes }}</div>
            </div>
        @endif
        @if($record->review_notes)
            <div class="col-span-2">
                <span class="text-xs text-gray-500 uppercase font-semibold">Review Notes</span>
                <div class="text-gray-700 dark:text-gray-300">{{ $record->review_notes }}</div>
            </div>
        @endif
    </div>

    <div class="overflow-x-auto border border-gray-200 dark:border-gray-800 rounded-lg">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-100 dark:bg-gray-800 text-xs uppercase text-gray-600 dark:text-gray-300">
                <tr>
                    <th class="px-4 py-2.5">Field</th>
                    <th class="px-4 py-2.5">Before</th>
                    <th class="px-4 py-2.5">Proposed</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                @forelse($keys as $key)
                    <tr class="bg-white dark:bg-gray-900">
                        <td class="px-4 py-2.5 font-medium text-gray-900 dark:text-gray-100">
                            {{ str($key)->replace('_', ' ')->title() }}
                        </td>
                        <td class="px-4 py-2.5 text-rose-700 dark:text-rose-300 bg-rose-50/40 dark:bg-rose-950/20">
                            {{ $formatValue($original[$key] ?? null) }}
                        </td>
                        <td class="px-4 py-2.5 text-emerald-700 dark:text-emerald-300 bg-emerald-50/40 dark:bg-emerald-950/20 font-medium">
                            {{ $formatValue($proposed[$key] ?? null) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-4 text-center text-gray-500">No field-level changes recorded.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
