<?php

require __DIR__.'/../app/Services/BookingRules.php';

use App\Services\BookingRules;

$zone = new DateTimeZone('America/Bogota');
$time = fn (string $clock) => new DateTimeImmutable("2026-12-15 $clock", $zone);
$check = static function (bool $result, string $description): void {
    if (!$result) {
        throw new RuntimeException($description);
    }
    echo "OK: $description".PHP_EOL;
};

$windows = BookingRules::mergeWindows([
    [$time('08:05'), $time('09:30')], [$time('09:30'), $time('12:00')],
    [$time('13:00'), $time('14:00')],
]);
$check(count($windows) === 2, 'Las franjas contiguas se unen y el descanso se conserva');
$check(BookingRules::covered($time('09:15'), $time('10:00'), $windows), 'Una cita puede atravesar franjas contiguas');
$check(!BookingRules::covered($time('11:45'), $time('12:30'), $windows), 'Una cita que atraviesa un descanso se rechaza');
$check(!BookingRules::overlaps($time('08:15'), $time('09:00'), $time('09:00'), $time('09:45')), 'El fin exacto permite una cita contigua');
$check(BookingRules::overlaps($time('08:30'), $time('09:15'), $time('09:00'), $time('09:45')), 'Un cruce parcial se rechaza');

$slots = BookingRules::starts($time('00:00'), $time('08:00'), $windows, [[$time('09:00'), $time('09:45')]], 45);
$starts = array_map(fn ($slot) => $slot[0]->format('H:i'), $slots);
$check($starts === ['08:15', '09:45', '10:00', '10:15', '10:30', '10:45', '11:00', '11:15', '13:00', '13:15'],
    'Disponibilidad con intervalos de quince minutos, cita ocupada y duración completa');
$check($slots[0][1]->format('H:i') === '09:00', 'La duración real de la especialidad define el fin');
$check(BookingRules::starts($time('00:00'), $time('14:00'), $windows, [], 45) === [], 'Se excluyen horas pasadas');
