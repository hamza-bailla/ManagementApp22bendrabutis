<?php

declare(strict_types=1);

/**
 * Lithuanian public holidays (Labour Code, art. 123), calculated for any year.
 * Easter uses the Gregorian "anonymous" algorithm, so the PHP calendar extension is not needed.
 */
final class LithuanianHolidays
{
    /** @return array<string,string> 'Y-m-d' => Lithuanian name, sorted by date */
    public static function forYear(int $year): array
    {
        if ($year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Year must be between 2000 and 2100.');
        }
        $easter = self::easterSunday($year);
        $days = [
            sprintf('%04d-01-01', $year) => 'Naujieji metai',
            sprintf('%04d-02-16', $year) => 'Lietuvos valstybės atkūrimo diena',
            sprintf('%04d-03-11', $year) => 'Lietuvos nepriklausomybės atkūrimo diena',
            $easter->format('Y-m-d') => 'Velykos',
            $easter->modify('+1 day')->format('Y-m-d') => 'Antroji Velykų diena',
            sprintf('%04d-05-01', $year) => 'Tarptautinė darbo diena',
            (new DateTimeImmutable("first sunday of may $year"))->format('Y-m-d') => 'Motinos diena',
            (new DateTimeImmutable("first sunday of june $year"))->format('Y-m-d') => 'Tėvo diena',
            sprintf('%04d-06-24', $year) => 'Rasos ir Joninių diena',
            sprintf('%04d-07-06', $year) => 'Valstybės (Lietuvos karaliaus Mindaugo karūnavimo) diena',
            sprintf('%04d-08-15', $year) => 'Žolinė',
            sprintf('%04d-11-01', $year) => 'Visų šventųjų diena',
            sprintf('%04d-11-02', $year) => 'Mirusiųjų atminimo (Vėlinių) diena',
            sprintf('%04d-12-24', $year) => 'Kūčios',
            sprintf('%04d-12-25', $year) => 'Kalėdos',
            sprintf('%04d-12-26', $year) => 'Antroji Kalėdų diena',
        ];
        ksort($days);
        return $days;
    }

    public static function easterSunday(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * Insert the public holidays of $year that are not in the table yet.
     * A date already used by a custom holiday is left alone.
     * @return int number of dates added
     */
    public static function load(PDO $pdo, int $year): int
    {
        $insert = $pdo->prepare('INSERT IGNORE INTO holidays (holiday_group_id, holiday_date, name, is_custom) VALUES (NULL, ?, ?, 0)');
        $added = 0;
        foreach (self::forYear($year) as $date => $name) {
            $insert->execute([$date, $name]);
            $added += $insert->rowCount();
        }
        return $added;
    }
}
