<?php
declare(strict_types=1);

const PREFERENCES = [
    'language'=>['زبان پنل', ['fa'=>'فارسی', 'en'=>'English']],
    'theme'=>['ظاهر', ['light'=>'روز', 'dark'=>'شب']],
    'calendar'=>['تقویم', ['persian'=>'شمسی', 'gregory'=>'میلادی']],
];

function preferences(): array
{
    $row = query('SELECT * FROM preferences WHERE id=1')->fetch();
    $values = [];
    foreach (PREFERENCES as $name=>[, $choices]) {
        $value = $row[$name] ?? '';
        $values[$name] = isset($choices[$value]) ? $value : array_key_first($choices);
    }
    return $values;
}

function savePreferences(string $language, string $theme, string $calendar): void
{
    $values = compact('language','theme','calendar');
    foreach ($values as $name=>$value) {
        if (!isset(PREFERENCES[$name][1][$value])) throw new PanelError('درخواست نامعتبر است.');
    }
    query('INSERT INTO preferences(id,language,theme,calendar) VALUES(1,?,?,?)
        ON CONFLICT(id) DO UPDATE SET language=excluded.language, theme=excluded.theme, calendar=excluded.calendar',
        array_values($values));
}

function digits(int|string $number): string
{
    global $preferences;
    if ($preferences['language']==='en') return (string)$number;
    return strtr((string)$number, array_combine(range(0,9),mb_str_split('۰۱۲۳۴۵۶۷۸۹')));
}

function dateText(int $ts): string
{
    global $preferences;
    if (!$ts) return '—';
    $date = date('Y/m/d • H:i', $ts);
    if ($preferences['calendar']==='gregory') return digits($date);
    if (class_exists(IntlDateFormatter::class)) {
        static $formatter;
        $formatter ??= new IntlDateFormatter('en_US@calendar=persian', 0, 0,
            'Asia/Tehran', IntlDateFormatter::TRADITIONAL, 'yyyy/MM/dd • HH:mm');
        return digits($formatter->format($ts));
    }
    return '<span data-timestamp="'.$ts.'">'.digits($date).' (Gregorian)</span>';
}

function t(string $message): string
{
    global $preferences;
    if ($preferences['language'] === 'fa') return $message;
    static $english;
    $english ??= require __DIR__.'/en.php';
    // Older activity entries and errors can combine messages with IDs and HTTP codes.
    return $english[$message] ?? strtr($message, $english);
}
