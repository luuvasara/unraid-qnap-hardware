<?php
/* The Status checks of the Hardware tab (include/status.php, from QNAP Expansion's Status tab) against the kit's example
 * TL-D1600S server and variations of it. Run: php tests/status-test.php <work dir> (run-tests.sh stages the kit first). */
$W = rtrim((string)($argv[1] ?? ''), '/');
if ($W === '' || !is_dir($W)) { fwrite(STDERR, "usage: php tests/status-test.php <existing work dir>\n"); exit(2); }   // it deletes under it
$P = __DIR__ . '/../src/usr/local/emhttp/plugins/qnap-hardware';
if (!is_dir("$P/kit")) { fwrite(STDERR, "stage the kit first (run-tests.sh does)\n"); exit(2); }
$fail = 0;
$is = function (string $what, $got, $want) use (&$fail) {
  if ($got === $want) echo "ok   $what\n"; else { echo "FAIL $what: got " . json_encode($got) . ', want ' . json_encode($want) . "\n"; $fail = 1; }
};
$mk = function (string $d, array $links = [], bool $gone = false) {
  exec('rm -rf ' . escapeshellarg($d)); mkdir($d, 0755, true);
  $f = function () use ($d, $links, $gone) { $ENCLOSURE_FIXTURE = $d; $ENCLOSURE_FIXTURE_LINKS = $links; require __DIR__ . '/../kit/render/enclosure-fixture.php'; require __DIR__ . '/../kit/render/enclosure-state-fixture.php';
    if ($gone) require __DIR__ . '/../kit/render/enclosure-gone-fixture.php'; };
  $f();
};
require "$P/include/status.php";
// qnaphw_view() keeps its answer for the request; every case here reads a fresh view of its own tree
$st = function () { return qnaphw_status(enclosure_view(['cabling_file' => qnaphw_cfgdir() . '/enclosures.json'])); };
$detail = function ($s, $t) { foreach ($s['checks'] as $c) if ($c[0] === $t) return $c[2]; return null; };
$states = function ($s) { $o = []; foreach ($s['checks'] as $c) $o[$c[0]] = $c[1]; return $o; };
$mk("$W/a"); putenv("DRIVEMAP_ROOT=$W/a");
$s = $st();
$is('example unit: everything fine but the cabling', [$s['verdict'][0], $states($s)], ['warn', ['Card' => 'ok', 'Driver' => 'ok', 'PCIe links' => 'ok', 'PCIe errors' => 'ok', 'Drives' => 'ok', 'Cabling' => 'warn', 'Fans, LEDs, firmware' => 'info']]);
$is('cabling not confirmed: says where to confirm it in this plugin', strpos($detail($s, 'Cabling'), 'Confirm it on the Overview tab') !== false, true);
@mkdir("$W/a/boot/config/plugins/qnap-hardware", 0755, true);
file_put_contents("$W/a/boot/config/plugins/qnap-hardware/enclosures.json", '{"0000:01:00.0":[3,4,1,2]}');
$is('cabling confirmed here: all fine', $st()['verdict'], ['ok', 'The enclosure works: card, driver, links and drives are fine.']);
unlink("$W/a/boot/config/plugins/qnap-hardware/enclosures.json");
@mkdir("$W/a/boot/config/plugins/qnap-expansion", 0755, true);
file_put_contents("$W/a/boot/config/plugins/qnap-expansion/enclosures.json", '{"0000:01:00.0":[3,4,1,2]}');
$is('cabling confirmed in QNAP Expansion (its file left on the flash): counts too', $states($st())['Cabling'], 'ok');
$mk("$W/b", ['/0000:01:00.0' => ['5.0', 4, '8.0', 8]]); putenv("DRIVEMAP_ROOT=$W/b");
unlink("$W/b/sys/bus/pci/devices/0000:04:00.0/driver");
file_put_contents("$W/b/sys/bus/pci/devices/0000:03:00.0/aer_dev_correctable", "TOTAL_ERR_COR 12\n");
$s = $st(); $sx = $states($s);
$is('no driver, a trained-down card and AER errors are found', [$s['verdict'][0], $sx['Driver'], $sx['PCIe links'], $sx['PCIe errors']], ['fail', 'fail', 'warn', 'warn']);
$is('the details name them', [strpos($s['checks'][1][2], '0000:04:00.0 (no driver)') !== false, strpos($s['checks'][2][2], 'Card to slot: 5 GT/s x4 of 8 GT/s x8') !== false, strpos($s['checks'][3][2], '0000:03:00.0 correctable 12') !== false], [true, true, true]);
// counters that cannot be read are not "no errors": none readable -> info with its own wording; some readable -> counted on the readable ones
$mk("$W/n"); putenv("DRIVEMAP_ROOT=$W/n");
$okTxt = $detail($st(), 'PCIe errors');
foreach (glob("$W/n/sys/bus/pci/devices/*/aer_dev_*") as $f) unlink($f);
$s = $st();
$is('AER counters not readable: not "ok"', [$states($s)['PCIe errors'], strpos($detail($s, 'PCIe errors'), 'No PCIe errors counted') === false], ['info', true]);
$is('AER counters not readable: the text says what it means and what to do', $detail($s, 'PCIe errors'), 'PCIe error counters (AER) are not available for this card: the device does not report them. Nothing to do.');
$is('AER counters readable and zero: ok, unchanged text', $okTxt, 'No PCIe errors counted since boot (AER).');
$mk("$W/m"); putenv("DRIVEMAP_ROOT=$W/m");
$one = glob("$W/m/sys/bus/pci/devices/*/aer_dev_*"); unlink($one[0]);
$is('AER counters: some readable and zero stays ok', $states($st())['PCIe errors'], 'ok');
// four drives taken out while the server ran (their ports keep a link, as the empty ones do); ports that do not report their top speed
$mk("$W/g", [], true); putenv("DRIVEMAP_ROOT=$W/g");
$s = $st(); $dd = explode("\n", $detail($s, 'Drives'));
$is('gone: the Drives check counts the drives that answer and the bays that lost theirs', [$states($s)['Drives'], $dd[0]], ['warn', '8 drives in 16 bays; 4 bays lost their drive since the server started.']);
$is('gone: one fact per line: what the server saw, if on purpose, if not', [count($dd), strpos($dd[1], 'HDD1, HDD6, HDD9, HDD10: no drive answers any more.') === 0, $dd[2], strpos($dd[3], 'If not, they stopped answering') === 0],
    [5, true, 'If you removed them, nothing is wrong: this note clears at the next reboot.', true]);
$is('unknown top speed: no "below the port\'s speed" finding, says why it is not compared', [strpos($detail($s, 'Drives'), 'below the port'), $dd[4]],
    [false, 'The drives\' SATA links run at 6.0 Gbps. The ports do not report their top speed (the kernel shows "<unknown>"), so the links are not compared with it.']);
$html = qnaphw_status_html($s);
$is('render: details one fact per line, escaped', [substr_count($html, '<br>'), strpos($html, '(the kernel shows &quot;&lt;unknown&gt;&quot;)') !== false, strpos($html, '<unknown>') === false], [4, true, true]);
$mk("$W/s"); putenv("DRIVEMAP_ROOT=$W/s");
file_put_contents("$W/s/sys/class/ata_link/link32/sata_spd", "3.0 Gbps\n");
$s = $st();
$is('a known top speed is still compared: a slower link is found', [$states($s)['Drives'], strpos($detail($s, 'Drives'), 'SATA links below the port\'s top speed: HDD1 3.0 Gbps of 6.0 Gbps.') !== false], ['warn', true]);
exec('rm -rf ' . escapeshellarg("$W/c")); mkdir("$W/c/sys/bus/pci/devices", 0755, true); putenv("DRIVEMAP_ROOT=$W/c");
$s = $st();
$is('no card: says so', [$s['verdict'][0], $s['checks'][0][0], strpos($s['checks'][0][2], 'No card of a known enclosure found (looked for: ') === 0, strpos($s['checks'][0][2], 'QXP-1600eS-A1164 for the QNAP TL-D1600S') !== false], ['fail', 'Enclosure card', true, true]);
$html = qnaphw_status_html($s);
$is('render escapes and draws the checks', [strpos($html, 'No enclosure card found.') !== false, strpos($html, '<script') === false], [true, true]);
exit($fail);
