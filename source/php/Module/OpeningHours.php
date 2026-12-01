<?php

declare(strict_types=1);

namespace ModularityOpeningHours\Module;

/**
 * Class OpeningHours
 * @package ModularityOpeningHours\Module
 */
class OpeningHours extends \Modularity\Module
{
    public $slug = 'opening-hours';
    public $supports = [];

    public function init(): void
    {
        $this->nameSingular = __('OpeningHours', 'modularity-opening-hours');
        $this->namePlural = __('OpeningHours', 'modularity-opening-hours');
        $this->description = __('A opening-hours module.', 'modularity-opening-hours');
    }

    /**
     * Data array
     * @return array $data
     */
    public function data(): array
    {
        $data = [];
        $data = array_merge($data, (array) \Modularity\Helper\FormatObject::camelCase(
            $this->getFields(),
        ));

        $weekRepeater = $this->normalizeWeekRepeater($data['weekRepeater'] ?? null);
        $year = $this->getYear();
        $showYear = !empty($data['showYear']);
        $showWeekDates = !empty($data['showWeekDates']);
        $weeks = $this->buildWeeksFromRepeater($weekRepeater, $year, $showYear, $showWeekDates);
        $data['paginationBtnStyle'] = $data['paginationBtnStyle'] ?? 'text';
        $currentIndex = $this->getCurrentWeekIndex($weeks);
        $data['weeks'] = $weeks;
        $data['weeksJson'] = json_encode($weeks, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);
        $data['year'] = $year;
        $data['currentWeekIndex'] = $currentIndex;
        $data['currentWeek'] = $weeks[$currentIndex] ?? null;
        $data['totalWeeks'] = count($weeks);
        $data['hasPrev'] = $currentIndex > 0;
        $data['hasNext'] = $currentIndex < count($weeks) - 1;

        $showWeekNoInPaging = !empty($data['showWeekNoInPaging']);
        $showWeekNoInPaging = (bool) apply_filters(
            'ModularityOpeningHours/showWeekNoInPaging',
            $showWeekNoInPaging,
            $data,
            $this
        );
        $data['showWeekNoInPaging'] = $showWeekNoInPaging;
        $data['pagingInfo'] = apply_filters(
            'ModularityOpeningHours/pagingInfo',
            $this->buildPagingInfo($currentIndex, $weeks),
            $currentIndex,
            $weeks,
            $data,
            $this
        );
        $data['pagingWeekNumbers'] = apply_filters(
            'ModularityOpeningHours/pagingWeekNumbers',
            $this->buildPagingWeekNumbers($currentIndex, $weeks),
            $currentIndex,
            $weeks,
            $data,
            $this
        );

        $highlightToday = !empty($data['highlightToday']);
        $showTomorrow = !empty($data['showTomorrowHighlight']);
        $todayDay = $highlightToday ? $this->getTodayDay($weeks) : null;
        $todayDateKey = (new \DateTimeImmutable())->format('Y-m-d');
        $tomorrowDateKey = (new \DateTimeImmutable($todayDateKey . ' +1 day'))->format('Y-m-d');
        $tomorrowDay = $showTomorrow ? $this->getDayByDateKeyFromWeeks($weeks, $tomorrowDateKey) : null;

        $data['showTodayHighlight'] = $highlightToday && !empty($todayDay);
        $data['todayDay'] = $todayDay;
        $data['showTomorrowHighlight'] = $showTomorrow;
        $data['tomorrowDay'] = $tomorrowDay;
        $data['todayDateKey'] = $todayDateKey;

        $styles = [];
        if (!empty($data['backgroundColor'])) {
            $styles[] = 'background-color: ' . $data['backgroundColor'];
        }
        if (!empty($data['textColor'])) {
            $styles[] = 'color: ' . $data['textColor'];
        }
        $closedColor = strtolower(trim($data['textColor'] ?? '')) === 'white' ? '#FCA5A5' : '#a11818';
        $styles[] = '--closed-color: ' . $closedColor;
        $data['inlineStyle'] = implode('; ', $styles);

        return $data;
    }

    /**
     * Ensures weekRepeater is always an array of rows.
     * @param mixed $raw
     * @return array<int, array>
     */
    private function normalizeWeekRepeater($raw): array
    {
        if (!is_array($raw) || empty($raw)) {
            return [];
        }
        if (isset($raw[0]) && is_array($raw[0])) {
            return array_values($raw);
        }
        if (array_key_exists('weekNoFrom', $raw) || array_key_exists('weekNoTo', $raw)) {
            return [$raw];
        }
        return [];
    }

    /**
     * @return int
     */
    private function getYear(): int
    {
        if (isset($_GET['year']) && is_numeric($_GET['year'])) {
            return (int) $_GET['year'];
        }
        return (int) (new \DateTimeImmutable())->format('Y');
    }

    /**
     * @param array<int, array{weekLabel: string, weekNo?: int, days: array}> $weeks
     * @return int
     */
    private function getCurrentWeekIndex(array $weeks): int
    {
        if (empty($weeks)) {
            return 0;
        }
        if (isset($_GET['week']) && is_numeric($_GET['week'])) {
            return max(0, min((int) $_GET['week'], count($weeks) - 1));
        }
        $isoWeek = (int) (new \DateTimeImmutable())->format('W');
        foreach ($weeks as $i => $week) {
            if ((int) ($week['weekNo'] ?? 0) === $isoWeek) {
                return $i;
            }
        }
        foreach ($weeks as $i => $week) {
            if ((int) ($week['weekNo'] ?? 0) >= $isoWeek) {
                return $i;
            }
        }
        return count($weeks) - 1;
    }

    /**
     * Find today's day entry from the weeks array by dateKey.
     * @param array<int, array{weekLabel: string, weekNo?: int, days: array}> $weeks
     * @return array{name: string, date: string, dateKey: string, slots: array}|null
     */
    private function getTodayDay(array $weeks): ?array
    {
        $todayKey = (new \DateTimeImmutable())->format('Y-m-d');
        foreach ($weeks as $week) {
            foreach ($week['days'] as $day) {
                if (($day['dateKey'] ?? '') === $todayKey) {
                    return $day;
                }
            }
        }
        return null;
    }

    /**
     * Find a day by dateKey in the weeks array.
     * @param array<int, array{weekLabel: string, weekNo?: int, days: array}> $weeks
     * @param string $dateKey
     * @return array{name: string, date: string, dateKey: string, slots: array}|null
     */
    private function getDayByDateKeyFromWeeks(array $weeks, string $dateKey): ?array
    {
        if ($dateKey === '') {
            return null;
        }
        foreach ($weeks as $week) {
            foreach ($week['days'] ?? [] as $day) {
                if (($day['dateKey'] ?? '') === $dateKey) {
                    return $day;
                }
            }
        }
        return null;
    }

    /**
     * @param string $time ACF time (H:i:s or g:i a)
     * @return string H:i
     */
    private function normalizeTime(string $time): string
    {
        if ($time === '') {
            return '';
        }
        $dt = \DateTimeImmutable::createFromFormat('H:i:s', $time);
        if ($dt !== false) {
            return $dt->format('H:i');
        }
        $dt = \DateTimeImmutable::createFromFormat('g:i a', $time);
        if ($dt !== false) {
            return $dt->format('H:i');
        }
        return $time;
    }

    /**
     * @param mixed $extraRows Repeater rows (opens, closes, description) after camelCase.
     * @return array<int, array{open: string, close: string, label?: string}>
     */
    private function extraHourSlotsFromRepeater($extraRows): array
    {
        if (!is_array($extraRows) || $extraRows === []) {
            return [];
        }

        $slots = [];
        foreach ($extraRows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $open = $this->normalizeTime((string) ($row['opens'] ?? ''));
            $close = $this->normalizeTime((string) ($row['closes'] ?? ''));
            if ($open === '' || $close === '') {
                continue;
            }
            $label = trim((string) ($row['description'] ?? ''));
            $slot = ['open' => $open, 'close' => $close];
            if ($label !== '') {
                $slot['label'] = $label;
            }
            $slots[] = $slot;
        }

        return $slots;
    }

    /**
     * @param array<int, array<string, mixed>> $slots
     * @param string $primaryLabel
     * @param mixed $extraRows
     * @return array<int, array<string, mixed>>
     */
    private function mergeExtraHoursIntoSlots(array $slots, string $primaryLabel, $extraRows): array
    {
        if ($slots !== [] && !empty($slots[0]['closed'])) {
            return $slots;
        }

        $merged = [];
        foreach ($slots as $index => $slot) {
            if (!empty($slot['closed'])) {
                $merged[] = $slot;
                continue;
            }
            $label = $index === 0 ? trim($primaryLabel) : trim((string) ($slot['label'] ?? ''));
            $entry = [
                'open' => (string) ($slot['open'] ?? ''),
                'close' => (string) ($slot['close'] ?? ''),
            ];
            if ($label !== '') {
                $entry['label'] = $label;
            }
            $merged[] = $entry;
        }

        foreach ($this->extraHourSlotsFromRepeater($extraRows) as $extraSlot) {
            $merged[] = $extraSlot;
        }

        if ($merged === []) {
            return [['closed' => true]];
        }

        usort($merged, function (array $a, array $b): int {
            if (!empty($a['closed'])) {
                return 1;
            }
            if (!empty($b['closed'])) {
                return -1;
            }

            return strcmp((string) ($a['open'] ?? ''), (string) ($b['open'] ?? ''));
        });

        return $merged;
    }

    /**
     * Keep every shift when several special rows share a date.
     *
     * @param array<string, array{slots: array<int, array<string, mixed>>, description: string}> $allSpecialHours
     * @param string $dateKey
     * @param array<int, array<string, mixed>> $slots
     */
    private function rememberSpecialHours(array &$allSpecialHours, string $dateKey, array $slots): void
    {
        if (!isset($allSpecialHours[$dateKey])) {
            $allSpecialHours[$dateKey] = [
                'slots' => $slots,
                'description' => $this->dayDescriptionFromSlots($slots),
            ];
            return;
        }

        $merged = [];
        foreach ([$allSpecialHours[$dateKey]['slots'], $slots] as $set) {
            foreach ($set as $slot) {
                if (!empty($slot['closed'])) {
                    continue;
                }
                $merged[] = $slot;
            }
        }

        if ($merged === []) {
            $merged = [['closed' => true]];
        } else {
            usort($merged, function (array $a, array $b): int {
                return strcmp((string) ($a['open'] ?? ''), (string) ($b['open'] ?? ''));
            });
        }

        $allSpecialHours[$dateKey] = [
            'slots' => $merged,
            'description' => $this->dayDescriptionFromSlots($merged),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $slots
     */
    private function dayDescriptionFromSlots(array $slots): string
    {
        foreach ($slots as $slot) {
            if (!empty($slot['closed'])) {
                continue;
            }

            return trim((string) ($slot['label'] ?? ''));
        }

        return '';
    }

    /**
     * Parse date string from ACF date picker (d/m/Y format)
     * @param string $dateStr
     * @return \DateTimeImmutable|null
     */
    private function parseDate(string $dateStr): ?\DateTimeImmutable
    {
        if ($dateStr === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('d/m/Y', $dateStr);
        if ($dt !== false) {
            return $dt->setTime(0, 0, 0);
        }
        return null;
    }

    /**
     * Get localized month name (short)
     * @param int $month
     * @return string
     */
    private function getMonthName(int $month): string
    {
        $months = [
            1 => __('Jan', 'modularity-opening-hours'),
            2 => __('Feb', 'modularity-opening-hours'),
            3 => __('Mar', 'modularity-opening-hours'),
            4 => __('Apr', 'modularity-opening-hours'),
            5 => __('May', 'modularity-opening-hours'),
            6 => __('Jun', 'modularity-opening-hours'),
            7 => __('Jul', 'modularity-opening-hours'),
            8 => __('Aug', 'modularity-opening-hours'),
            9 => __('Sep', 'modularity-opening-hours'),
            10 => __('Oct', 'modularity-opening-hours'),
            11 => __('Nov', 'modularity-opening-hours'),
            12 => __('Dec', 'modularity-opening-hours'),
        ];
        return $months[$month] ?? '';
    }

    /**
     * @param array<int, array> $repeater
     * @param int $year
     * @param bool $showYear
     * @param bool $showWeekDates
     * @return array<int, array{weekLabel: string, weekNo: int, days: array<int, array{name: string, shortName: string, date: string, slots: array}>}>
     */
    private function buildWeeksFromRepeater(array $repeater, int $year, bool $showYear = true, bool $showWeekDates = true): array
    {
        $weeks = [];
        $dayNames = [
            1 => __('Monday', 'modularity-opening-hours'),
            2 => __('Tuesday', 'modularity-opening-hours'),
            3 => __('Wednesday', 'modularity-opening-hours'),
            4 => __('Thursday', 'modularity-opening-hours'),
            5 => __('Friday', 'modularity-opening-hours'),
            6 => __('Saturday', 'modularity-opening-hours'),
            7 => __('Sunday', 'modularity-opening-hours'),
        ];
        $dayShortNames = [
            1 => __('Mon', 'modularity-opening-hours'),
            2 => __('Tue', 'modularity-opening-hours'),
            3 => __('Wed', 'modularity-opening-hours'),
            4 => __('Thu', 'modularity-opening-hours'),
            5 => __('Fri', 'modularity-opening-hours'),
            6 => __('Sat', 'modularity-opening-hours'),
            7 => __('Sun', 'modularity-opening-hours'),
        ];

        // Collect all special opening hours by date from all repeater rows
        $allSpecialHours = [];

        foreach ($repeater as $row) {
            if (!is_array($row)) {
                continue;
            }

            $weekNoFrom = (int) ($row['weekNoFrom'] ?? 0);
            $weekNoTo = (int) ($row['weekNoTo'] ?? 0);

            // Validate week numbers
            if ($weekNoFrom < 1 || $weekNoFrom > 53) {
                continue;
            }
            if ($weekNoTo < 1 || $weekNoTo > 53) {
                $weekNoTo = $weekNoFrom;
            }
            if ($weekNoTo < $weekNoFrom) {
                $weekNoTo = $weekNoFrom;
            }

            $mode = $row['scheduleMode'] ?? 'standard';
            if ($mode !== 'granular') {
                $mode = 'standard';
            }

            // Build day slots: granular = per-day, standard = Mon-Fri / Sat / Sun
            $daySlotsByDow = [];
            $dayDescriptionsByDow = [];
            if ($mode === 'granular') {
                $granularMap = [
                    1 => ['opens' => 'mondayOpens', 'closes' => 'mondayCloses', 'closed' => 'mondayIsClosed', 'description' => 'mondayDescription', 'extraHours' => 'mondayExtraHours'],
                    2 => ['opens' => 'tuesdayOpens', 'closes' => 'tuesdayCloses', 'closed' => 'tuesdayIsClosed', 'description' => 'tuesdayDescription', 'extraHours' => 'tuesdayExtraHours'],
                    3 => ['opens' => 'wednesdayOpens', 'closes' => 'wednesdayCloses', 'closed' => 'wednesdayIsClosed', 'description' => 'wednesdayDescription', 'extraHours' => 'wednesdayExtraHours'],
                    4 => ['opens' => 'thursdayOpens', 'closes' => 'thursdayCloses', 'closed' => 'thursdayIsClosed', 'description' => 'thursdayDescription', 'extraHours' => 'thursdayExtraHours'],
                    5 => ['opens' => 'fridayOpens', 'closes' => 'fridayCloses', 'closed' => 'fridayIsClosed', 'description' => 'fridayDescription', 'extraHours' => 'fridayExtraHours'],
                    6 => ['opens' => 'saturdayOpens', 'closes' => 'saturdayCloses', 'closed' => 'saturdayIsClosed', 'description' => 'saturdayDescription', 'extraHours' => 'saturdayExtraHours'],
                    7 => ['opens' => 'sundayOpens', 'closes' => 'sundayCloses', 'closed' => 'sundayIsClosed', 'description' => 'sundayDescription', 'extraHours' => 'sundayExtraHours'],
                ];
                for ($dow = 1; $dow <= 7; $dow++) {
                    $m = $granularMap[$dow];
                    $closed = !empty($row[$m['closed']]);
                    $open = $this->normalizeTime((string) ($row[$m['opens']] ?? ''));
                    $close = $this->normalizeTime((string) ($row[$m['closes']] ?? ''));
                    $daySlotsByDow[$dow] = ($closed || $open === '' || $close === '')
                        ? [['closed' => true]]
                        : [['open' => $open, 'close' => $close]];
                    $primaryLabel = trim((string) ($row[$m['description']] ?? ''));
                    $daySlotsByDow[$dow] = $this->mergeExtraHoursIntoSlots(
                        $daySlotsByDow[$dow],
                        $primaryLabel,
                        $row[$m['extraHours']] ?? null
                    );
                    $dayDescriptionsByDow[$dow] = $this->dayDescriptionFromSlots($daySlotsByDow[$dow]);
                }
            } else {
                $closedMonFri = !empty($row['closedWeekdays']);
                $monFriOpen = $this->normalizeTime((string) ($row['opens'] ?? ''));
                $monFriClose = $this->normalizeTime((string) ($row['closes'] ?? ''));
                $monFriSlots = (!$closedMonFri && $monFriOpen !== '' && $monFriClose !== '')
                    ? [['open' => $monFriOpen, 'close' => $monFriClose]]
                    : [['closed' => true]];
                $weekdayDescription = trim((string) ($row['weekdayDescription'] ?? ''));
                $saturdayDescription = trim((string) ($row['saturdayDescription'] ?? ''));
                $sundayDescription = trim((string) ($row['sundayDescription'] ?? ''));
                $closedSat = !empty($row['closedSaturday']);
                $satOpen = $this->normalizeTime((string) ($row['opensSaturday'] ?? ''));
                $satClose = $this->normalizeTime((string) ($row['closesSaturday'] ?? ''));
                $satSlots = $closedSat || $satOpen === '' || $satClose === ''
                    ? [['closed' => true]]
                    : [['open' => $satOpen, 'close' => $satClose]];
                $closedSun = !empty($row['closedSunday']);
                $sunOpen = $this->normalizeTime((string) ($row['opensSunday'] ?? ''));
                $sunClose = $this->normalizeTime((string) ($row['closesSunday'] ?? ''));
                $sunSlots = $closedSun || $sunOpen === '' || $sunClose === ''
                    ? [['closed' => true]]
                    : [['open' => $sunOpen, 'close' => $sunClose]];
                $daySlotsByDow = [
                    1 => $monFriSlots,
                    2 => $monFriSlots,
                    3 => $monFriSlots,
                    4 => $monFriSlots,
                    5 => $monFriSlots,
                    6 => $satSlots,
                    7 => $sunSlots,
                ];
                $standardExtras = [
                    1 => $row['weekdayExtraHours'] ?? null,
                    2 => $row['weekdayExtraHours'] ?? null,
                    3 => $row['weekdayExtraHours'] ?? null,
                    4 => $row['weekdayExtraHours'] ?? null,
                    5 => $row['weekdayExtraHours'] ?? null,
                    6 => $row['saturdayExtraHours'] ?? null,
                    7 => $row['sundayExtraHours'] ?? null,
                ];
                $standardLabels = [
                    1 => $weekdayDescription,
                    2 => $weekdayDescription,
                    3 => $weekdayDescription,
                    4 => $weekdayDescription,
                    5 => $weekdayDescription,
                    6 => $saturdayDescription,
                    7 => $sundayDescription,
                ];
                for ($dow = 1; $dow <= 7; $dow++) {
                    $daySlotsByDow[$dow] = $this->mergeExtraHoursIntoSlots(
                        $daySlotsByDow[$dow],
                        $standardLabels[$dow],
                        $standardExtras[$dow]
                    );
                    $dayDescriptionsByDow[$dow] = $this->dayDescriptionFromSlots($daySlotsByDow[$dow]);
                }
            }

            // Collect special opening hours (by date) from this row
            $specialHours = $row['specialOpeningHours'] ?? [];
            $specialHours = is_array($specialHours) ? $specialHours : [];
            
            foreach ($specialHours as $special) {
                if (!is_array($special)) {
                    continue;
                }
                $specialDate = $this->parseDate((string) ($special['specialOpeningDate'] ?? ''));
                if ($specialDate === null) {
                    continue;
                }
                $dateKey = $specialDate->format('Y-m-d');
                $specialOpen = $this->normalizeTime((string) ($special['opensThisDay'] ?? ''));
                $specialClose = $this->normalizeTime((string) ($special['closesThisDay'] ?? ''));
                $specialDescription = trim((string) ($special['specialOpeningHoursDescription'] ?? ''));
                $closedThisDay = !empty($special['closedThisDay']);

                if (!$closedThisDay && $specialOpen !== '' && $specialClose !== '') {
                    $specialSlots = [['open' => $specialOpen, 'close' => $specialClose]];
                } else {
                    $specialSlots = [['closed' => true]];
                }
                $specialSlots = $this->mergeExtraHoursIntoSlots(
                    $specialSlots,
                    $specialDescription,
                    $special['extraHours'] ?? null
                );
                $this->rememberSpecialHours($allSpecialHours, $dateKey, $specialSlots);
            }

            // Generate weeks for the range
            for ($currentWeekNo = $weekNoFrom; $currentWeekNo <= $weekNoTo; $currentWeekNo++) {
                $weekOne = new \DateTimeImmutable("{$year}-01-04");
                $monday = $weekOne->modify('monday this week')->modify('+' . ($currentWeekNo - 1) . ' weeks');
                $weekEnd = $monday->modify('+6 days');
                
                $weekLabel = $this->buildWeekLabel($currentWeekNo, $year, $monday, $weekEnd, $showYear, $showWeekDates);

                // Build days with actual dates
                $days = [];
                for ($dayOffset = 0; $dayOffset < 7; $dayOffset++) {
                    $dayDate = $monday->modify("+{$dayOffset} days");
                    $dayOfWeek = (int) $dayDate->format('N');
                    $dateKey = $dayDate->format('Y-m-d');

                    // Determine base slots for this day of week
                    $baseSlots = $daySlotsByDow[$dayOfWeek] ?? [['closed' => true]];

                    // Check for special hours override for this specific date
                    $specialEntry = $allSpecialHours[$dateKey] ?? null;
                    $slots = $specialEntry !== null ? $specialEntry['slots'] : $baseSlots;
                    $description = $specialEntry !== null
                        ? trim((string) ($specialEntry['description'] ?? ''))
                        : ($dayDescriptionsByDow[$dayOfWeek] ?? '');

                    // Format date as "17 feb" (day + short month name)
                    $formattedDate = $dayDate->format('j') . ' ' . $this->getMonthName((int) $dayDate->format('n'));

                    $days[] = [
                        'name' => $dayNames[$dayOfWeek],
                        'shortName' => $dayShortNames[$dayOfWeek],
                        'date' => $formattedDate,
                        'dateKey' => $dateKey,
                        'slots' => $slots,
                        'description' => $description,
                    ];
                }

                $weeks[] = [
                    'weekLabel' => $weekLabel,
                    'weekNo' => $currentWeekNo,
                    'days' => $days,
                ];
            }
        }

        // Sort by week number
        usort($weeks, fn($a, $b) => $a['weekNo'] <=> $b['weekNo']);

        // Remove duplicate week numbers (later entries in original data win)
        $seen = [];
        $uniqueWeeks = [];
        foreach (array_reverse($weeks) as $week) {
            if (!isset($seen[$week['weekNo']])) {
                $seen[$week['weekNo']] = true;
                $uniqueWeeks[] = $week;
            }
        }

        $result = array_reverse($uniqueWeeks);

        // Apply special hours to all weeks (for dates that fall within their range)
        foreach ($result as &$week) {
            foreach ($week['days'] as &$day) {
                $dateKey = $day['dateKey'];
                if (isset($allSpecialHours[$dateKey])) {
                    $day['slots'] = $allSpecialHours[$dateKey]['slots'];
                    $day['description'] = $allSpecialHours[$dateKey]['description'] ?? '';
                }
            }
        }

        return $result;
    }

    /**
     * Build week label based on display settings
     * @param int $weekNo
     * @param int $year
     * @param \DateTimeImmutable $monday
     * @param \DateTimeImmutable $weekEnd
     * @param bool $showYear
     * @param bool $showWeekDates
     * @return string
     */
    private function buildWeekLabel(int $weekNo, int $year, \DateTimeImmutable $monday, \DateTimeImmutable $weekEnd, bool $showYear, bool $showWeekDates): string
    {
        $startDate = $monday->format('j') . ' ' . $this->getMonthName((int) $monday->format('n'));
        $endDate = $weekEnd->format('j') . ' ' . $this->getMonthName((int) $weekEnd->format('n'));

        if ($showYear && $showWeekDates) {
            return sprintf(
                /* translators: 1: ISO week number, 2: year, 3: week start (day and month), 4: week end (day and month). */
                __('Week %1$s %2$s (%3$s – %4$s)', 'modularity-opening-hours'),
                (string) $weekNo,
                (string) $year,
                $startDate,
                $endDate
            );
        }

        if ($showYear && !$showWeekDates) {
            return sprintf(
                /* translators: 1: ISO week number, 2: year. */
                __('Week %1$s %2$s', 'modularity-opening-hours'),
                (string) $weekNo,
                (string) $year
            );
        }

        if (!$showYear && $showWeekDates) {
            return sprintf(
                /* translators: 1: ISO week number, 2: week start (day and month), 3: week end (day and month). */
                __('Week %1$s (%2$s – %3$s)', 'modularity-opening-hours'),
                (string) $weekNo,
                $startDate,
                $endDate
            );
        }

        // Neither year nor dates
        return sprintf(
            /* translators: 1: ISO week number. */
            __('Week %1$s', 'modularity-opening-hours'),
            (string) $weekNo
        );
    }

    /**
     * @param int $currentIndex
     * @param array<int, array{weekNo?: int}> $weeks
     * @return string
     */
    private function buildPagingInfo(int $currentIndex, array $weeks): string
    {
        $total = count($weeks);
        if ($total === 0) {
            return '';
        }

        return ($currentIndex + 1) . ' / ' . $total;
    }

    /**
     * @param int $currentIndex
     * @param array<int, array{weekNo?: int}> $weeks
     * @return array<int, array{weekNo: int, isCurrent: bool}>
     */
    private function buildPagingWeekNumbers(int $currentIndex, array $weeks): array
    {
        $total = count($weeks);
        if ($total === 0) {
            return [];
        }

        $items = [];

        if ($currentIndex > 0) {
            $items[] = [
                'weekNo' => (int) ($weeks[$currentIndex - 1]['weekNo'] ?? $currentIndex),
                'isCurrent' => false,
            ];
        }

        $items[] = [
            'weekNo' => (int) ($weeks[$currentIndex]['weekNo'] ?? ($currentIndex + 1)),
            'isCurrent' => true,
        ];

        if ($currentIndex < $total - 1) {
            $items[] = [
                'weekNo' => (int) ($weeks[$currentIndex + 1]['weekNo'] ?? ($currentIndex + 2)),
                'isCurrent' => false,
            ];
        }

        return $items;
    }

    /**
     * Blade Template
     * @return string
     */
    public function template(): string
    {
        return 'opening-hours.blade.php';
    }

    /**
     * Style - Register & adding css
     * @return void
     */
    public function style(): void
    {
        $this->wpEnqueue?->add('css/modularity-opening-hours.css', [], '1.1.1');
    }

    /**
     * Script - Register & adding js
     * @return void
     */
    public function script(): void
    {
        $scriptFile = \ModularityOpeningHours\Helper\CacheBust::name('js/modularity-opening-hours.js');
        if ($scriptFile) {
            $this->wpEnqueue?->add($scriptFile, [], null, true);
        }
    }
}