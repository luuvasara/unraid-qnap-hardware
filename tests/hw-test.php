<?php
/* Offline tests of qnap-hardware's logic against the made-up server of tests/mkserver.sh. Run: php tests/hw-test.php <server dir> */
$K = $argv[1];
putenv("DRIVEMAP_ROOT=$K");
$P = __DIR__ . '/../src/usr/local/emhttp/plugins/qnap-hardware';
// the package layout: the kit next to the plugin's files
if (!is_dir("$P/kit")) { fwrite(STDERR, "stage the kit first (run-tests.sh does)\n"); exit(2); }
require "$P/include/issues.php";
require "$P/include/qnaphw-anon.php";
require_once __DIR__ . "/../kit/render/hwfx/lib/hwfx.php";
$fail = 0;
$is = function (string $what, $got, $want) use (&$fail) {
  if ($got === $want) echo "ok   $what\n"; else { echo "FAIL $what: got " . json_encode($got) . ', want ' . json_encode($want) . "\n"; $fail = 1; }
};
$v = qnaphw_view();
$u = $v['units'][0];
$is('one unit, the card and its controllers', [count($v['units']), $u['card'], count($u['hw']['controllers'])], [1, 'QXP-1600eS-A1164', 4]);
$is('cfg defaults and whitelist', qnaphw_cfg(), ['MAIN_BADGES' => 'yes', 'HISTORY' => 'yes']);
file_put_contents("$K/boot/config/plugins/qnap-hardware/qnap-hardware.cfg", "MAIN_BADGES=\"no\"\nHISTORY=\"\$(touch $K/PWNED)\"\n");
$is('cfg: a bad value falls back, nothing is run', [qnaphw_cfg(), file_exists("$K/PWNED")], [['MAIN_BADGES' => 'no', 'HISTORY' => 'yes'], false]);
copy("$P/default/qnap-hardware.cfg", "$K/boot/config/plugins/qnap-hardware/qnap-hardware.cfg");
// history
$line = qnaphw_sample_line($v, 1000);
$is('sample line: every drive of a bay, standby as s', [substr($line, 0, 5), strpos($line, '1.HDD2=sdj:s') !== false, strpos($line, '1.HDD11=sdl:37') !== false, substr_count($line, '='), strpos($line, 'SSD4')], ['1000 ', true, true, 12, false]);
$h = qnaphw_history();
$is('history: a day of samples parsed', [count($h), count($h[0]['v']), $h[count($h) - 1]['v']['1.HDD2']['standby']], [1440, 12, true]);
file_put_contents("$K/var/run/qnap-hardware/history", "x 1.HDD1=sdk:36\n2000 1.HDD1=sdk:36 1.HDD2=../etc:3 junk 9.HDD3=sdz:999x\n", FILE_APPEND);
$h2 = qnaphw_history();
$is('history: odd lines and fields are skipped', [count($h2), array_keys(end($h2)['v'])], [1441, ['1.HDD1']]);
$is('history: since', count(qnaphw_history(time() - 3600)) <= 61, true);
$st = qnaphw_history_state();
$is('history state', $st['samples'], 1442);
// SMART counters from Unraid's report
$is('SMART counters of a slot', qnaphw_smart_attrs('dev5'), ['realloc' => 0, 'pending' => 0, 'crc' => 14]);
$is('SMART: a slot name that is not one', qnaphw_smart_attrs('../../etc/passwd'), []);
// known issues
$iss = []; foreach (qnaphw_issues($v) as $i) $iss[$i['id']] = $i['state'];
$is('issues on the measured unit: cabling not confirmed, the rest fine', $iss, ['link-trained-down' => 'ok', 'pcie-errors' => 'ok', 'sata-link-slow' => 'ok', 'cabling-not-confirmed' => 'warn', 'cold-start-missing' => 'info', 'hot-swap' => 'info']);
file_put_contents("$K/sys/bus/pci/devices/0000:05:00.0/aer_dev_correctable", "TOTAL_ERR_COR 7\n");
file_put_contents("$K/sys/class/ata_link/link33/sata_spd", "3.0 Gbps\n");
$v2 = enclosure_view(['cabling_file' => "$K/none.json"]); foreach ($v2['units'] as &$x) $x['hw'] = enclosure_hw($x, $x['bays'], $K); unset($x);
$iss2 = []; foreach (qnaphw_issues($v2) as $i) $iss2[$i['id']] = [$i['state'], $i['status']];
$is('issues: AER errors and a slow SATA link are found', [$iss2['pcie-errors'], $iss2['sata-link-slow']], [['warn', 'QNAP TL-D1600S 1, 0000:05:00.0: 7 correctable'], ['warn', 'QNAP TL-D1600S 1, HDD8: 3.0 Gbps of 6.0 Gbps']]);
file_put_contents("$K/sys/bus/pci/devices/0000:05:00.0/aer_dev_correctable", "TOTAL_ERR_COR 0\n");
file_put_contents("$K/sys/class/ata_link/link33/sata_spd", "6.0 Gbps\n");
// 2026-12-11: cabling confirmed in another plugin (QNAP Expansion keeps its own enclosures.json): the issue row says it is confirmed, by unit
$C = "$K-cab"; exec('rm -rf ' . escapeshellarg($C)); @mkdir("$C/qnap-expansion", 0755, true); @mkdir("$C/qnap-hardware", 0755, true);
file_put_contents("$C/qnap-expansion/enclosures.json", json_encode([$v['units'][0]['switch'] => $v['units'][0]['cabling']]));
$vc = enclosure_view(['cabling_file' => "$C/qnap-hardware/enclosures.json"]); foreach ($vc['units'] as &$x) $x['hw'] = enclosure_hw($x, $x['bays'], $K); unset($x);
$ic = []; foreach (qnaphw_issues($vc) as $i) $ic[$i['id']] = [$i['state'], $i['status']];
$is('cabling confirmed in another plugin: the issue is not seen, and the row says the cabling is confirmed', [$vc['units'][0]['confirmed'], $ic['cabling-not-confirmed']], [true, ['ok', 'Not seen on this server: the cabling of QNAP TL-D1600S 1 is confirmed']]);
$is('other checks keep the plain wording', $ic['pcie-errors'], ['ok', 'Not seen on this server']);
$fw = qnaphw_firmware($v);
$is('firmware: enclosure and card not readable, each drive\'s revision', [$fw[0]['value'], $fw[1]['value'], count($fw), $fw[2]['value']], ['not readable', 'not readable', 14, '0001']);
// 2026-12-11: four drives taken out while the server ran (ports keep a link, as the empty ones do); no port reports its top speed
$G = "$K-gone"; exec('rm -rf ' . escapeshellarg($G)); mkdir($G, 0755, true);
(function () use ($G) { $ENCLOSURE_FIXTURE = $G; foreach (['enclosure-fixture', 'enclosure-state-fixture', 'enclosure-gone-fixture'] as $f) require __DIR__ . "/../kit/render/$f.php"; })();
putenv("DRIVEMAP_ROOT=$G");
$vg = enclosure_view(['cabling_file' => "$G/none.json"]); foreach ($vg['units'] as &$x) $x['hw'] = enclosure_hw($x, $x['bays'], $G); unset($x);   // qnaphw_view() keeps the first server's view
$ug = $vg['units'][0];
$pg = []; foreach ($ug['hw']['controllers'] as $c) foreach ($c['ports'] as $p) $pg[$p['ata']] = $p;
$is('gone: the bays whose drive went away, the empty ones stay empty', [array_values(array_map(function ($b) { return $b['bay']; }, array_filter($ug['bays'], function ($b) { return $b['state'] === 'gone'; }))), count(array_filter($ug['bays'], function ($b) { return $b['state'] === 'empty'; }))],
    [['HDD9', 'HDD10', 'HDD1', 'HDD6'], 4]);
$ig = []; foreach (qnaphw_issues($vg) as $i) $ig[$i['id']] = [$i['state'], $i['status']];
$is('unknown top speed: the slow-link issue is not raised', $ig['sata-link-slow'], ['ok', 'Not seen on this server']);
$is('hardware ports: every port with its bay, also empty and gone ones', [$pg['ata30']['bay'], $pg['ata32']['bay'], $pg['ata32']['gone'], $pg['ata32']['limit']], ['HDD3', 'HDD1', true, null]);
$is('firmware rows only for drives that answer', count(qnaphw_firmware($vg)), 10);
putenv("DRIVEMAP_ROOT=$K");
// the anonymiser: values of every kind planted, none survives
$known = qnaphw_anon_known(['disks_ini' => "$K/var/local/emhttp/disks.ini", 'devs_ini' => "$K/var/local/emhttp/devs.ini", 'block' => "$K/sys/block",
                            'usbdev' => "$K/none", 'dmi' => "$K/none", 'hostname' => "$K/etc/hostname", 'passwd' => "$K/none", 'bylabel' => "$K/none"]);
$serial = '';   // a SATA disk has no serial in sysfs: it is in its by-id link (and lsblk)
foreach (glob("$K/dev/disk/by-id/ata-*") as $l) if (basename(readlink($l)) === 'sdk') $serial = substr(strrchr(basename($l), '_'), 1);
$plant = "sdk serial $serial in /dev/disk/by-id/ata-WDC_WD40EFPX_$serial\nhost nas-example up\nmac 00:11:22:33:44:55 ip 10.0.0.7 ip6 fe80::1ff:fe23:4567:890a\n"
       . "uuid 0a1b2c3d-1111-4000-8000-00000000000a LABEL=\"media disk\" wwn-0x5000c500a1b2c3d4\nSerial Number:    ZXCV1234\n";
[$t, $n] = qnaphw_anonymise($plant, $known);
$left = array_filter([$serial, 'nas-example', '00:11:22:33:44:55', '10.0.0.7', 'fe80::1ff:fe23:4567:890a', '0a1b2c3d-1111', 'media disk', '0x5000c500a1b2c3d4', 'ZXCV1234'], function ($x) use ($t) { return stripos($t, $x) !== false; });
$is('anonymiser: nothing planted survives', array_values($left), []);
$is('anonymiser: the same value, the same placeholder', substr_count($t, '<serial-1>'), 2);
// an MBR partition id written as PARTUUID=... and bare (blkid, fstab, the kernel's command line) is one value: one placeholder
[$t2] = qnaphw_anonymise("root=PARTUUID=12345678-01 and by-partuuid/12345678-01 and UUID=3e6be9de-8139-11d1-9106-a43f08d823a6\n", $known);
$is('anonymiser: PARTUUID= and the bare partition id get the same placeholder', [substr_count($t2, '<partuuid-1>'), substr_count($t2, '<uuid-1>'), strpos($t2, '12345678') === false], [2, 1, true]);
// SATA serials where a real host has them: no sysfs "serial" attribute (that is NVMe only), the serial in VPD page 0x80
// S1 (sibling kind): every disk id form the producer side writes (Unraid's disks.ini/devs.ini "id"): with and without the
// "_3<16 hex>" WWN suffix, NVMe, a USB bridge id with its "-0:0" LUN, and shapes that cannot be split. No fixture serial and
// no fixture WWN may be left in the report, and an id that cannot be split is masked whole.
$s1 = ['WDC_WD40EFPX-68C6CN0_WD-EXAMPLE0001', 'ST4000VN006-3CW104_EXAMPLE0002', 'Samsung_SSD_980_1TB_EXAMPLE0003', 'Generic_Flash_Disk_EXAMPLE0004', 'ODDSHAPEEXAMPLE0005', 'Model_X_A1'];
$w1 = ['3500a07510e8d9a01', '3500a07510e8d9a02', '3500a07510e8d9a03'];
$ids = ["{$s1[0]}_{$w1[0]}", "{$s1[1]}_{$w1[1]}", $s1[2], "{$s1[3]}-0:0", $s1[4]];
$ini = ''; foreach ($ids as $j => $id) $ini .= "[d$j]\nid=\"$id\"\n";
@mkdir("$K/s1"); file_put_contents("$K/s1/disks.ini", $ini);
$ks = qnaphw_anon_known(['disks_ini' => "$K/s1/disks.ini", 'devs_ini' => "$K/none", 'block' => "$K/none", 'udevdata' => "$K/none", 'usbdev' => "$K/none",
                         'dmi' => "$K/none", 'hostname' => "$K/none", 'passwd' => "$K/none", 'bylabel' => "$K/none"]);
$rep = ''; foreach ($ids as $id) $rep .= "/dev/disk/by-id/ata-$id\n$id\n";
$rep .= "{$s1[0]} {$s1[1]} {$s1[2]} {$s1[3]} wwn={$w1[0]} {$w1[1]} {$s1[4]}\n";
[$ts] = qnaphw_anonymise($rep, $ks);
$left = []; foreach (array_merge(array_slice($s1, 0, 5), array_slice($w1, 0, 2)) as $v) if (stripos($ts, $v) !== false) $left[] = $v;
$is('anonymiser: no serial and no WWN of any disk-id form survives', $left, []);
// and in udev's database. With Unraid's state files out of reach (a drive Unraid does not list, or a report from a tree
// without them) each serial must still be known. The truth: lsblk.json of the example host the server is built from.
$host = __DIR__ . '/../kit/render/hwfx/hosts/16bay-sata-jbod';
$sat = []; foreach (hwfx_json($host, 'lsblk')['blockdevices'] as $b) if ($b['tran'] === 'sata' && ($b['serial'] ?? '') !== '') $sat[] = $b['serial'];
$k2 = qnaphw_anon_known(['disks_ini' => "$K/none", 'devs_ini' => "$K/none", 'block' => "$K/sys/block", 'udevdata' => "$K/run/udev/data",
                         'usbdev' => "$K/none", 'dmi' => "$K/none", 'hostname' => "$K/none", 'passwd' => "$K/none", 'bylabel' => "$K/none"]);
$is('anonymiser without disks.ini/devs.ini: every SATA serial known (' . count($sat) . ')', array_values(array_diff($sat, $k2['serial'])), []);
$is('anonymiser: a SATA serial is replaced in a report line', strpos(qnaphw_anonymise("sdk {$sat[0]} ok", $k2)[0], $sat[0]), false);
unlink(realpath("$K/sys/block/sdk/device") . '/vpd_pg80');
$k3 = qnaphw_anon_known(['disks_ini' => "$K/none", 'devs_ini' => "$K/none", 'block' => "$K/sys/block", 'udevdata' => "$K/run/udev/data",
                         'usbdev' => "$K/none", 'dmi' => "$K/none", 'hostname' => "$K/none", 'passwd' => "$K/none", 'bylabel' => "$K/none"]);
$is('anonymiser without vpd_pg80: the serial from udev ID_SERIAL_SHORT, and ID_SERIAL whole', [array_values(array_diff($sat, $k3['serial'])), count(preg_grep('/^WDC_WD40EFPX_/', $k3['serial'])) > 0], [[], true]);
exit($fail);
