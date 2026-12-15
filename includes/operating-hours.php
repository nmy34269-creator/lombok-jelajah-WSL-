<?php
declare(strict_types=1);

function formatStoreOperatingHours(string $hours): string
{
    $hours = trim($hours);
    if ($hours === '') return '';

    $days = [
        ['Sunday', 'Sun', 'Minggu'],
        ['Monday', 'Mon', 'Senin'],
        ['Tuesday', 'Tue', 'Tues', 'Selasa'],
        ['Wednesday', 'Wed', 'Rabu'],
        ['Thursday', 'Thu', 'Thur', 'Thurs', 'Kamis'],
        ['Friday', 'Fri', 'Jumat'],
        ['Saturday', 'Sat', 'Sabtu'],
    ];
    $dayIndexes = [];
    foreach ($days as $index => $aliases) {
        foreach ($aliases as $alias) $dayIndexes[strtolower($alias)] = $index;
    }

    $schedule = array_fill(0, 7, null);
    foreach (explode('|', $hours) as $entry) {
        $parts = array_map('trim', explode(',', $entry));
        if (count($parts) !== 3) continue;

        $dayIndex = $dayIndexes[strtolower($parts[0])] ?? null;
        if ($dayIndex === null) continue;
        $schedule[$dayIndex] = formatStoreOperatingPeriod($parts[1], $parts[2]);
    }

    if (count(array_filter($schedule, static fn($period): bool => $period !== null)) > 0) {
        $periods = array_values(array_filter($schedule, static fn($period): bool => $period !== null));
        if (count($periods) === 7 && count(array_unique($periods)) === 1) {
            return 'Setiap hari · ' . $periods[0];
        }

        $groups = [];
        for ($index = 0; $index < 7;) {
            if ($schedule[$index] === null) {
                $index++;
                continue;
            }

            $end = $index;
            while ($end < 6 && $schedule[$end + 1] === $schedule[$index]) $end++;
            $dayLabel = $index === $end
                ? $days[$index][count($days[$index]) - 1]
                : $days[$index][count($days[$index]) - 1] . '–' . $days[$end][count($days[$end]) - 1];
            $groups[] = $dayLabel . ' · ' . $schedule[$index];
            $index = $end + 1;
        }
        return implode(' | ', $groups);
    }

    $hours = preg_replace('/\b(?:every day|daily)\b/iu', 'Setiap hari', $hours) ?? $hours;
    foreach ($days as $aliases) {
        $label = $aliases[count($aliases) - 1];
        foreach (array_slice($aliases, 0, -1) as $alias) {
            $hours = preg_replace('/\b' . preg_quote($alias, '/') . '\b/iu', $label, $hours) ?? $hours;
        }
    }
    $hours = preg_replace_callback(
        '/(?<!\d)(\d{1,2}(?:[.:]\d{1,2})?\s*(?:am|pm)?)\s*(?:-|–|—|to|sampai)\s*(\d{1,2}(?:[.:]\d{1,2})?\s*(?:am|pm)?)(?!\d)/iu',
        static function (array $match): string {
            $start = formatStoreOperatingTime($match[1]);
            $end = formatStoreOperatingTime($match[2]);
            return $start !== null && $end !== null ? $start . '–' . $end : $match[0];
        },
        $hours
    ) ?? $hours;
    $hours = preg_replace('/\b(Setiap hari|Minggu|Senin|Selasa|Rabu|Kamis|Jumat|Sabtu)\s*-\s*(?=Minggu|Senin|Selasa|Rabu|Kamis|Jumat|Sabtu)/iu', '$1–', $hours) ?? $hours;
    $dayLabel = '(?:Setiap hari|Minggu|Senin|Selasa|Rabu|Kamis|Jumat|Sabtu)(?:\s*[–-]\s*(?:Minggu|Senin|Selasa|Rabu|Kamis|Jumat|Sabtu))?';
    $hours = preg_replace('/(' . $dayLabel . ')\s*(?:[,;:]?\s*)(?=\d)/iu', '$1 · ', $hours) ?? $hours;
    return trim($hours);
}

function formatStoreOperatingPeriod(string $opening, string $closing): string
{
    if (preg_match('/\b(?:closed|tutup|libur)\b/iu', $opening . ' ' . $closing)) return 'Tutup';
    if (preg_match('/\b(?:24\s*hours|24\s*jam)\b/iu', $opening . ' ' . $closing)) return '24 jam';

    $start = formatStoreOperatingTime($opening);
    $end = formatStoreOperatingTime($closing);
    if ($start !== null && $end !== null) return $start . '–' . $end;
    return trim($opening . ($closing !== '' ? '–' . $closing : ''));
}

function formatStoreOperatingTime(string $value): ?string
{
    if (!preg_match('/^\s*(\d{1,2})(?:[.:](\d{1,2}))?\s*(am|pm)?\s*$/i', $value, $match)) return null;

    $hour = (int) $match[1];
    $minute = isset($match[2]) ? (int) $match[2] : 0;
    $meridiem = strtolower($match[3] ?? '');
    if ($minute > 59 || $hour > ($meridiem === '' ? 24 : 12)) return null;
    if ($meridiem !== '') {
        if ($hour < 1) return null;
        $hour = ($hour % 12) + ($meridiem === 'pm' ? 12 : 0);
    }
    return sprintf('%02d.%02d', $hour, $minute);
}
