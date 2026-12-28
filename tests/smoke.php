<?php

/**
 * Dependency-free check of the parser: `php tests/smoke.php`
 *
 * Every notice, warning and deprecation raised by the library fails the run.
 */

use intouch\ical\Duration;
use intouch\ical\iCal;
use intouch\ical\Line;
use intouch\ical\Parser;
use intouch\ical\Query;

error_reporting(-1);
date_default_timezone_set('America/New_York');

set_error_handler(function ($severity, $message, $file, $line) {
    // expressions silenced with @ are meant to be quiet
    if (!(error_reporting() & $severity)) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

spl_autoload_register(function ($class) {
    $path = dirname(__DIR__) . '/' . str_replace('\\', '/', $class) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

$failures = 0;

function check($label, $expected, $actual)
{
    global $failures;

    if ($expected === $actual) {
        echo "ok   $label\n";
        return;
    }

    $failures++;
    echo "FAIL $label: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}

$ical = new iCal(__DIR__ . '/smoke.ics');
$events = $ical->getEvents();
$format = 'Y-m-d H:i';

check('calendar title', 'Smoke Test Calendar', $ical->getCalendarInfo()->getTitle());
check('calendar is iterable', true, count(iterator_to_array($ical->getCalendarInfo())) > 0);
check('event count, to-do skipped', 6, count($events));
check('unfolded, unescaped summary', 'Open house, folded over two lines', $events[0]->getSummary());
check('description newline', "Line one\nLine two", $events[0]->getDescription());
check('zoned start', '2026-09-15 18:00', date($format, $events[0]->getStart()));
check('all-day start', '2026-11-26 00:00', date($format, $events[1]->getStart()));
check('all-day event', true, $events[1]->isWholeDay());
check('missing description', null, $events[1]->getDescription());
check('end from duration', '2026-10-01 11:30', date($format, $events[2]->getEnd()));
check('recurrence-id', '20260921T090000', $events[4]->getProperty('recurrence-id'));

$occurrences = array();
foreach ($events[3]->getFrequency()->getAllOccurrences() as $ts) {
    $occurrences[] = date('m-d', $ts);
}
check('weekly rule with EXDATE', array('09-07', '09-21', '09-28'), $occurrences);

$occurrences = array();
foreach ($events[5]->getFrequency()->getAllOccurrences() as $ts) {
    $occurrences[] = date('m-d', $ts);
}
check('monthly BYDAY rule without EXDATE', array('09-08', '10-13', '11-10'), $occurrences);

check('zone name', 'EDT', $ical->getTimeZoneInfo('America/New_York')->getTimeZoneName(strtotime('2026-07-01')));
check('zone without daylight saving', '+0000', $ical->getTimeZoneInfo('Etc/UTC')->getOffset(strtotime('2026-07-01')));

$sorted = Query::Sort($ical, 'summary');
check('sort by property', 'Duration only', $sorted[0]->getSummary());

$line = new Line('DTSTART;TZID=America/New_York;VALUE=DATE-TIME:20260101T000000');
check('line params', array('tzid' => 'America/New_York', 'value' => 'DATE-TIME'), iterator_to_array($line));
check('line count', 2, count($line));
check('line offset', 'America/New_York', $line['TZID']);
check('negative duration', -900, call_user_func(array(new Duration('-PT15M'), 'getDuration')));

$latin1 = tempnam(sys_get_temp_dir(), 'ics');
file_put_contents($latin1, "BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:1\nSUMMARY:Caf\xE9 night\nDTSTART:20260101T000000Z\nEND:VEVENT\nEND:VCALENDAR\n");
$events = call_user_func(array(new iCal($latin1), 'getEvents'));
unlink($latin1);
check('ISO-8859-1 feed becomes UTF-8', "Caf\xC3\xA9 night", $events[0]->getSummary());

$html = new iCal();
Parser::ParseString('<html><body>404</body></html>', $html);
check('not a calendar: no events', array(), $html->getEvents());
check('not a calendar: no calendar info', null, $html->getCalendarInfo());

echo $failures ? "\n$failures failed\n" : "\nall passed on PHP " . PHP_VERSION . "\n";
exit($failures ? 1 : 0);
