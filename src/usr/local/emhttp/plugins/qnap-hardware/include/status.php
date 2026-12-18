<?php
/* status.php - the Status section at the top of the Hardware tab: is the enclosure's card there and working, and what was
 * checked (moved here from QNAP Expansion's Status tab on 2026-12-18, when that plugin became part of this one).
 * READ-ONLY: it judges the view qnaphw_view() already read from sysfs and Unraid's state files; runs no command, opens no drive.
 * qnaphw_status() returns the checks and a verdict; qnaphw_status_html() draws them. Tests: tests/status-test.php. */
require_once __DIR__ . '/qnaphw.php';

/* ['checks' => [[title, ok|warn|fail|info, detail (one fact per line), group], ...], 'verdict' => [state, text]] */
function qnaphw_status(array $v): array {
  $checks = [];
  $grp = 'This server';
  $add = function ($t, $s, $d) use (&$checks, &$grp) { $checks[] = [$t, $s, $d, $grp]; };
  if (!$v['units']) {
    $add('Enclosure card', 'fail', $v['candidates']
      ? 'A QNAP controller is in this server, but it is not laid out like a known card: ' . implode('; ', array_map(function ($c) { return "{$c['address']} ({$c['id']}, subsystem {$c['subsystem']})"; }, $v['candidates'])) . '.'
      : 'No card of a known enclosure found (looked for: ' . implode(', ', array_map(function ($p) { return "{$p['card']} for the {$p['name']}"; }, $v['profiles'])) . ').');
  }
  foreach ($v['units'] as $u) {
    $hw = $u['hw'] ?? enclosure_hw($u, $u['bays'], qnaphw_root());
    $grp = "{$u['name']} {$u['unit']}";
    $add('Card', 'ok', "{$u['card']} at {$u['switch']}: PCIe switch with " . count($u['controllers']) . ' SATA controllers (' . implode(', ', $u['controllers']) . "), subsystem {$u['subsystem']}.");
    $bad = array_filter($hw['controllers'], function ($c) { return $c['driver'] !== 'ahci'; });
    $add('Driver', $bad ? 'fail' : 'ok', $bad ? 'Not bound to the ahci driver: ' . implode(', ', array_map(function ($c) { return $c['address'] . ($c['driver'] !== '' ? " ({$c['driver']})" : ' (no driver)'); }, $bad)) . '.'
      : 'Every controller runs on the kernel\'s standard ahci driver; no extra driver is needed.');
    $down = array_filter($u['links'], function ($l) { return $l['state'] !== 'ok'; });
    $add('PCIe links', $down ? 'warn' : 'ok', $down ? implode('; ', array_map(function ($l) { return "{$l['name']}: " . enclosure_link_text($l['speed'], $l['width']) . ' of ' . enclosure_link_text($l['want_speed'], $l['want_width']) . " ({$l['state']})"; }, $down)) . '.'
      : 'All ' . count($u['links']) . ' links run at the speed and width both ends can do (card: ' . enclosure_link_text($u['links'][0]['speed'] ?? null, $u['links'][0]['width'] ?? null) . ').');
    // counters that cannot be read are not "no errors": none readable gives a note of its own, some readable are counted
    $errs = []; $read = 0;
    foreach (array_merge([['address' => $u['switch'], 'aer' => $hw['switch_aer']]], $hw['controllers']) as $c)
      foreach ($c['aer'] as $k => $x) { if ($x !== null) $read++; if ($x) $errs[] = "{$c['address']} $k $x"; }
    $add('PCIe errors', $errs ? 'warn' : ($read ? 'ok' : 'info'), $errs ? 'Errors counted since boot (AER): ' . implode(', ', $errs) . '. Correctable ones are fixed by the link itself; many of them point at a loose card or riser.'
      : ($read ? 'No PCIe errors counted since boot (AER).' : 'PCIe error counters (AER) are not available for this card: the device does not report them. Nothing to do.'));
    $slow = []; $speeds = []; $open = 0;
    foreach ($hw['controllers'] as $c) foreach ($c['ports'] as $p) {
      if ($p['device'] === '') continue;
      if (enclosure_port_slow($p)) $slow[] = ($p['bay'] ?: $p['device']) . " {$p['speed']} of {$p['limit']}";
      if ($p['limit'] === null) $open++;
      if ($p['speed'] !== '') $speeds[$p['speed']] = true;
    }
    $gone = enclosure_gone_advice($u['bays']);
    $lines = [enclosure_counts_text($u) . ($u['unplaced'] ? ', ' . count($u['unplaced']) . ' on the card without a bay' : '') . '.'];
    foreach ($gone as $l) $lines[] = $l;
    if ($slow) $lines[] = 'SATA links below the port\'s top speed: ' . implode(', ', $slow) . '. A slower link often means a worn cable or a loose drive.';
    elseif ($open) $lines[] = 'The drives\' SATA links run at ' . implode(', ', array_keys($speeds)) . '. The ports do not report their top speed (the kernel shows "<unknown>"), so the links are not compared with it.';
    else $lines[] = 'Every SATA link runs at the port\'s full speed.';
    $add('Drives', ($gone || $slow) ? 'warn' : 'ok', implode("\n", $lines));
    $mapped = $u['cabling'] && $u['ports_known'];
    $add('Cabling', $u['confirmed'] ? 'ok' : 'warn', !$mapped ? 'The bays of this profile are not mapped.' : ($u['confirmed'] ? 'Confirmed: every drive is shown in its bay.'
      : 'Not confirmed: the bays follow the unit the profile was measured on. Confirm it on the Overview tab: Locate a drive, then set the cabling under the bay map.'));
    $ems = array_unique(array_map(function ($c) { return $c['ems']; }, $hw['controllers']), SORT_REGULAR);
    $add('Fans, LEDs, firmware', 'info', 'Not reachable from the server: the enclosure shows no SES device' . ($hw['ses'] ? ' (an SES device exists, but not for this card)' : '')
      . ', no USB link' . ($ems === [false] ? ', and its controllers offer no AHCI enclosure management (LED messages)' : '') . '. The enclosure runs its own fans and lights; see Fans and LEDs below.');
  }
  $states = array_column($checks, 1);
  $verdict = in_array('fail', $states, true) ? ['fail', $v['units'] ? 'The enclosure is found, but something is wrong: see the checks.' : 'No enclosure card found.']
    : (in_array('warn', $states, true) ? ['warn', 'The enclosure works; some checks need a look.'] : ['ok', 'The enclosure works: card, driver, links and drives are fine.']);
  return ['checks' => $checks, 'verdict' => $verdict];
}

function qnaphw_status_html(array $s): string {
  $icon = ['ok' => 'fa-check green-text', 'warn' => 'fa-warning orange-text', 'fail' => 'fa-times red-text', 'info' => 'fa-info-circle'];
  $word = ['ok' => 'OK', 'warn' => 'Check', 'fail' => 'Problem', 'info' => 'Note'];
  [$vs, $vt] = $s['verdict'];
  $o = '<div class="title"><span class="left"><i class="fa fa-heartbeat title"></i>Status</span></div>'
     . '<p class="qhw-verdict"><i class="fa ' . $icon[$vs] . '" aria-hidden="true"></i> <strong>' . qnaphw_h($vt) . "</strong></p>\n";
  $groups = [];
  foreach ($s['checks'] as $c) $groups[$c[3]][] = $c;
  foreach ($groups as $g => $list) {
    $o .= '<div class="qhw-scroll"><table class="unraid qhw-t qhw-checks"><caption class="qhw-cap">' . qnaphw_h("$g: what was checked") . '</caption><thead><tr><th scope="col">Check</th><th scope="col">Result</th><th scope="col">Details</th></tr></thead><tbody>';
    foreach ($list as [$t, $st, $d])
      $o .= '<tr><th scope="row">' . qnaphw_h($t) . '</th><td class="qhw-nowrap"><i class="fa ' . $icon[$st] . '" aria-hidden="true"></i> ' . $word[$st] . '</td><td>' . nl2br(qnaphw_h($d), false) . '</td></tr>';
    $o .= "</tbody></table></div>\n";
  }
  return $o;
}
