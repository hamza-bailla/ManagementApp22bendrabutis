<?php

declare(strict_types=1);

section('Helpers, holidays, XLSX, budget');

test('minutesBetween calculates whole minutes on the same day', function () {
    assertSame(480, minutesBetween('09:00', '17:00'));
    assertSame(1, minutesBetween('23:58', '23:59'));
    assertSame(450, minutesBetween('08:15:00', '15:45:00'));
});

test('minutesBetween rejects leaving before/equal arrival and non-time input', function () {
    assertThrows(fn() => minutesBetween('17:00', '09:00'));
    assertThrows(fn() => minutesBetween('09:00', '09:00'));
    assertThrows(fn() => minutesBetween('now', '+1 hour'));
    assertThrows(fn() => minutesBetween('25:00', '26:00'));
});

test('date/month/time validation', function () {
    assertTrue(isValidDate('2028-02-29'), 'leap day');
    assertTrue(!isValidDate('2026-02-29'), 'not a leap year');
    assertTrue(!isValidDate('2026-1-5'), 'needs leading zeros');
    assertTrue(isValidMonth('2026-12') && !isValidMonth('2026-13'), 'months');
    assertTrue(isValidTime('00:00') && isValidTime('23:59') && !isValidTime('24:00') && !isValidTime('9:00'), 'times');
});

test('password policy', function () {
    assertTrue(passwordProblem('Short1!') !== null, 'too short');
    assertTrue(passwordProblem('alllowercase123!') !== null, 'no uppercase');
    assertTrue(passwordProblem('NoSymbolsHere123') !== null, 'no symbol');
    assertSame(null, passwordProblem('Strong-Password-2026'));
});

test('formatMinutes and initials', function () {
    assertSame('8:05', formatMinutes(485));
    assertSame('0:00', formatMinutes(0));
    assertSame('RP', initials('Rugilė Petraitė'));
    assertSame('J', initials('Jonas'));
});

test('Lithuanian public holidays: 16 per year, Easter dates correct', function () {
    assertSame(16, count(LithuanianHolidays::forYear(2026)));
    assertSame('2024-03-31', LithuanianHolidays::easterSunday(2024)->format('Y-m-d'));
    assertSame('2025-04-20', LithuanianHolidays::easterSunday(2025)->format('Y-m-d'));
    assertSame('2026-04-05', LithuanianHolidays::easterSunday(2026)->format('Y-m-d'));
    assertSame('2027-03-28', LithuanianHolidays::easterSunday(2027)->format('Y-m-d'));
    $h = LithuanianHolidays::forYear(2026);
    assertTrue(isset($h['2026-04-06'], $h['2026-05-03'], $h['2026-06-07'], $h['2026-12-24']), 'Easter Monday, Mother\'s day, Father\'s day, Christmas Eve');
});

test('translation falls back to English and fills placeholders', function () {
    assertSame('Labas, Jonas.', t('Hello, {name}.', ['name' => 'Jonas'], 'lt'));
    assertSame('Hello, Jonas.', t('Hello, {name}.', ['name' => 'Jonas'], 'en'));
    assertSame('Some untranslated text', t('Some untranslated text', [], 'lt'));
    assertSame('PUIKU', t(appSettings()['status']['labels']['good'], [], 'lt'));
});

test('XLSX file is a valid ZIP whose parts inflate with matching CRC', function () {
    $bytes = Xlsx::build([['Name', 'Hours'], ['Rugilė', 8.5], ['=1+1', 2]], 'Report 2026-12');
    assertSame("PK\x03\x04", substr($bytes, 0, 4));
    $offset = 0;
    $names = [];
    while (substr($bytes, $offset, 4) === "PK\x03\x04") {
        $h = unpack('Vsig/vver/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen', substr($bytes, $offset, 30));
        $name = substr($bytes, $offset + 30, $h['nlen']);
        $data = gzinflate(substr($bytes, $offset + 30 + $h['nlen'] + $h['elen'], $h['csize']));
        assertSame($h['crc'], crc32($data), "CRC of $name");
        $names[$name] = $data;
        $offset += 30 + $h['nlen'] + $h['elen'] + $h['csize'];
    }
    assertTrue(isset($names['xl/worksheets/sheet1.xml'], $names['[Content_Types].xml']), 'sheet and content types present');
    assertContains('t="inlineStr"', $names['xl/worksheets/sheet1.xml']);
    assertContains('<v>8.5</v>', $names['xl/worksheets/sheet1.xml']);
    assertNotContains('<f>', $names['xl/worksheets/sheet1.xml'], 'text starting with = is never a formula');
    assertSame('AA', Xlsx::column(26));
});

test('JPEG metadata stripping removes EXIF (APP1) segments', function () {
    // SOI, APP1 "Exif" segment, a COM segment, SOS with 2 bytes of data, EOI
    $jpeg = "\xFF\xD8" . "\xFF\xE1\x00\x08Exif\x00\x00" . "\xFF\xFE\x00\x05hi!" . "\xFF\xDA\x00\x02\x11\x22" . "\xFF\xD9";
    $clean = stripJpegMetadata($jpeg);
    assertNotContains('Exif', $clean);
    assertNotContains('hi!', $clean);
    assertSame("\xFF\xD8", substr($clean, 0, 2));
    assertThrows(fn() => stripJpegMetadata('not a jpeg'));
});

require_once dirname(__DIR__, 2) . '/app/budget-helpers.php';
test('budget helpers (cents, formatting, payment status)', function () {
    assertSame(12500, budgetParseCents('125'));
    assertSame(1234, budgetParseCents('12,34'));
    assertSame(null, budgetParseCents('-1.00'));
    assertSame(null, budgetParseCents('1.234'));
    assertSame('1234.56', budgetDecimal(123456));
    assertSame('-0,50 €', budgetEuro(-50));
    assertSame('Partially Paid', budgetPaymentStatus(10000, 2500));
});
