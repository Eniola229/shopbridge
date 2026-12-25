<?php

// Checks the pure rules of Stages 6 and 7 without Laravel: php tests/smoke/ai_smoke.php [some.mp4 seconds]
require __DIR__.'/../../app/Services/Ai/Media/Mp4.php';

$root = __DIR__.'/../../app/Services/Ai/';
$failed = 0;
$check = function (string $name, bool $ok) use (&$failed) {
    echo ($ok ? 'ok    ' : 'FAIL  ').$name."\n";
    $failed += $ok ? 0 : 1;
};
/** Lifts one static method out of a class that needs the framework to load. */
$lift = function (string $file, string $method) use ($root): Closure {
    preg_match('/public static function '.$method.'\((.*?)\n    \}\n/s', file_get_contents($root.$file), $m) || exit("Cannot find $method\n");

    return eval('return static function('.$m[1]."\n};");
};

$lengths = $lift('Videos.php', 'lengths');
$check('one scene, 8s plan: only 5', $lengths([5], 1, 8) === [5]);
$check('4 scenes, 30s plan, 5 and 10', $lengths([5, 10], 4, 30) === [5, 10, 15, 20, 25, 30]);
$check('never above the longest video', max($lengths([5, 10], 8, 24)) <= 24);

$known = $lift('SalesAgent.php', 'amountsAreKnown');
$data = json_encode(['price' => 'NGN 5,000.00', 'fee' => 'NGN 1,500.00']);
$check('price from the records passes', $known('It is NGN 5,000 with NGN 1,500 delivery.', $data));
$check('invented price is refused', ! $known('I can do it for NGN 4,000.', $data));
$check('symbol price is checked too', ! $known('Only ₦99 today', $data));
$check('plain numbers are not prices', $known('We have 3 sizes.', $data));

$mp4 = $argv[1] ?? null;
if ($mp4) {
    $got = \App\Services\Ai\Media\Mp4::seconds(file_get_contents($mp4));
    $check('MP4 length read ('.$got.'s)', $got !== null && abs($got - (float) ($argv[2] ?? 0)) < 0.2);
}
$check('not an MP4 gives null', \App\Services\Ai\Media\Mp4::seconds('nothing here') === null);
exit($failed ? 1 : 0);
