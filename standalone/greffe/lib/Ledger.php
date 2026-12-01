<?php
/**
 * Compet+
 * Copyright (c) SX Upgrade
 * Source-visible proprietary software.
 * See LICENSE.md for details.
 */
declare(strict_types=1);

namespace CompetplusModules\Greffe;

/**
 * Server-side mirror of core/engine/greffe-pricing.js (buildGreffeLedger, allocateClubPayment, owedCents)
 * and of the bundle shaping in core/repositories/sqlite/greffe.sqlite.repository.js
 * (shapeBundle), for the Quiver+ registration desk (api/v1/features/app/GreffeApp.php), which
 * cannot run the browser's modules. Same rules, same amounts, kept identical by
 * tests/greffe/greffe-ledger.parity.test.js — change both together.
 */
final class Ledger
{
  public const PAYMENT_METHODS = ['cash', 'card', 'cheque', 'transfer', 'other'];

  private static function text($value): string
  {
    return trim((string)($value ?? ''));
  }

  private static function cents($value): int
  {
    return (int)round((float)($value ?? 0));
  }

  private static function json($value, $fallback)
  {
    $decoded = json_decode((string)$value, true);
    return $decoded === null ? $fallback : $decoded;
  }

  /** Model::bundle() raw rows -> the shaped bundle (shapeBundle). */
  public static function shape(array $raw): array
  {
    $persons = [];
    $payments = [];
    $config = [];
    foreach ($raw['parameters'] ?? [] as $row) {
      $name = (string)($row['MpParameter'] ?? '');
      if ($name === 'cfg') $config = self::json($row['MpValue'] ?? '', []) ?: [];
      elseif (str_starts_with($name, 'p.')) $persons[substr($name, 2)] = self::json($row['MpValue'] ?? '', []) ?: [];
      elseif (str_starts_with($name, 'pay.')) {
        $payment = self::json($row['MpValue'] ?? '', null);
        if (is_array($payment)) $payments[] = $payment;
      }
    }
    usort($payments, fn($a, $b) => strcmp((string)($a['at'] ?? ''), (string)($b['at'] ?? '')));
    $t = $raw['tournament'] ?? null;
    return [
      'tournament' => $t ? [
        'id' => (int)$t['ToId'], 'code' => (string)$t['ToCode'], 'name' => (string)$t['ToName'],
        'currency' => trim((string)($t['ToCurrency'] ?? '')) ?: 'EUR',
      ] : null,
      'entries' => array_map(fn($r) => [
        'id' => (int)$r['EnId'],
        'code' => (string)($r['EnCode'] ?? ''),
        // Ianseo: EnFirstName is the family name, EnName the given name.
        'firstName' => (string)($r['EnName'] ?? ''),
        'lastName' => (string)($r['EnFirstName'] ?? ''),
        'division' => (string)($r['EnDivision'] ?? ''),
        'cls' => (string)($r['EnClass'] ?? ''),
        'ageClass' => (string)($r['EnAgeClass'] ?? ''),
        'pays' => (int)($r['EnPays'] ?? 1),
        'ianseoStatus' => (int)($r['EnStatus'] ?? 0),
        'session' => (int)($r['QuSession'] ?? 0),
        'targetNo' => (string)($r['QuTargetNo'] ?? ''),
        'clubCode' => (string)($r['CoCode'] ?? ''),
        'clubName' => (string)($r['CoName'] ?? ''),
      ], $raw['entries'] ?? []),
      'sessions' => array_map(fn($r) => [
        'order' => (int)$r['SesOrder'], 'name' => (string)($r['SesName'] ?? ''),
        'start' => preg_replace('/^0000-00-00.*$/', '', (string)($r['SesDtStart'] ?? '')),
      ], $raw['sessions'] ?? []),
      'accPrices' => array_map(fn($r) => ['divClass' => (string)($r['APDivClass'] ?? ''), 'priceCents' => (int)round((float)($r['APPrice'] ?? 0) * 100)], $raw['accPrices'] ?? []),
      'ianseo' => [
        'checkedIn' => array_values(array_map(fn($r) => (int)$r['AEId'], array_filter($raw['acc'] ?? [], fn($r) => (int)$r['AEOperation'] === 1))),
        'paid' => array_values(array_map(fn($r) => (int)$r['AEId'], array_filter($raw['acc'] ?? [], fn($r) => (int)$r['AEOperation'] === 3))),
      ],
      'config' => $config,
      'persons' => $persons,
      'payments' => $payments,
    ];
  }

  public static function personKey(array $entry): string
  {
    $code = strtoupper(self::text($entry['code'] ?? ''));
    return $code !== '' ? $code : '#' . (int)($entry['id'] ?? 0);
  }

  private static function patternMatches($patterns, $value): bool
  {
    if (!is_array($patterns) || !$patterns) return true;
    $target = strtoupper(self::text($value));
    foreach ($patterns as $raw) {
      $pattern = strtoupper(self::text($raw));
      if ($pattern === '') continue;
      if (str_ends_with($pattern, '*') ? str_starts_with($target, substr($pattern, 0, -1)) : $target === $pattern) return true;
    }
    return false;
  }

  public static function matchTariff(array $tariffs, array $entry): ?array
  {
    $best = null;
    $bestScore = -1;
    foreach ($tariffs as $tariff) {
      if (!is_array($tariff['ranks'] ?? null) || !$tariff['ranks']) continue;
      if (!self::patternMatches($tariff['divisions'] ?? null, $entry['division'] ?? '')) continue;
      if (!self::patternMatches($tariff['classes'] ?? null, $entry['cls'] ?? '')) continue;
      if (!self::patternMatches($tariff['ageClasses'] ?? null, $entry['ageClass'] ?? '')) continue;
      $score = count(array_filter(['divisions', 'classes', 'ageClasses'], fn($k) => is_array($tariff[$k] ?? null) && $tariff[$k]));
      if ($score > $bestScore) {
        $best = $tariff;
        $bestScore = $score;
      }
    }
    return $best;
  }

  public static function rankPrice(array $tariff, int $rank): int
  {
    $ranks = is_array($tariff['ranks'] ?? null) ? array_values($tariff['ranks']) : [];
    if (!$ranks) return 0;
    return max(0, self::cents($ranks[min(max(1, $rank), count($ranks)) - 1]));
  }

  private static function ianseoPrice(array $accPrices, array $entry): ?int
  {
    $divClass = strtoupper(self::text($entry['division'] ?? '') . self::text($entry['cls'] ?? ''));
    foreach ($accPrices as $row) {
      $pattern = strtoupper(self::text($row['divClass'] ?? ''));
      if ($pattern === '') continue;
      $regex = '/^' . str_replace(['%', '_'], ['.*', '.'], preg_quote($pattern, '/')) . '$/';
      // preg_quote does not escape % and _, so the SQL wildcards above survive it.
      if (preg_match($regex, $divClass)) return self::cents($row['priceCents'] ?? 0);
    }
    return null;
  }

  /**
   * Splits a payment over what is still owed (allocateClubPayment): people in name order, and for a
   * ledger person each départ in time order, one allocation per départ. $entryIds restricts it.
   */
  public static function allocate(array $people, int $amountCents, ?array $entryIds = null): array
  {
    $left = max(0, $amountCents);
    $only = $entryIds === null ? null : array_flip(array_map('intval', $entryIds));
    $allocations = [];
    usort($people, fn($a, $b) => self::localeCompare(self::text($a['name'] ?? ''), self::text($b['name'] ?? '')));
    foreach ($people as $person) {
      if ($left <= 0) break;
      if (is_array($person['departures'] ?? null)) {
        foreach ($person['departures'] as $dep) {
          if ($left <= 0) break;
          if ($only !== null && !isset($only[(int)$dep['entryId']])) continue;
          $share = min($left, max(0, self::cents($dep['priceCents'] ?? 0) - self::cents($dep['paidCents'] ?? 0)));
          if ($share <= 0) continue;
          $allocations[] = ['person' => $person['key'], 'entryId' => (int)$dep['entryId'], 'amountCents' => $share];
          $left -= $share;
        }
        continue;
      }
      $share = min($left, max(0, self::cents($person['balanceCents'] ?? 0)));
      if ($share <= 0) continue;
      $allocations[] = ['person' => $person['key'], 'amountCents' => $share];
      $left -= $share;
    }
    return ['allocations' => $allocations, 'unallocatedCents' => $left];
  }

  /** What the given départs (all when $entryIds is null) still owe (owedCents). */
  public static function owed(array $people, ?array $entryIds = null): int
  {
    $only = $entryIds === null ? null : array_flip(array_map('intval', $entryIds));
    $total = 0;
    foreach ($people as $person) {
      foreach ($person['departures'] ?? [] as $dep) {
        if ($only !== null && !isset($only[(int)$dep['entryId']])) continue;
        $total += max(0, self::cents($dep['priceCents'] ?? 0) - self::cents($dep['paidCents'] ?? 0));
      }
    }
    return $total;
  }

  /** String.prototype.localeCompare: ICU root collation when intl is there, else accents and case folded. */
  private static function localeCompare(string $a, string $b): int
  {
    static $collator = null;
    if ($collator === null && class_exists('\Collator')) $collator = new \Collator('root');
    if ($collator) return (int)$collator->compare($a, $b);
    $fold = fn(string $s) => strtolower((string)(class_exists('\Normalizer') ? preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($s, \Normalizer::FORM_D)) : $s));
    return strcmp($fold($a), $fold($b)) ?: strcmp($a, $b);
  }

  /** buildGreffeLedger() on a shaped bundle. */
  public static function build(array $bundle): array
  {
    $config = is_array($bundle['config'] ?? null) ? $bundle['config'] : [];
    $accredited = array_flip(array_map('intval', $bundle['ianseo']['checkedIn'] ?? []));
    $sessions = [];
    foreach ($bundle['sessions'] ?? [] as $s) $sessions[(int)$s['order']] = $s;
    $tariffs = is_array($config['tariffs'] ?? null) ? $config['tariffs'] : [];
    $byPerson = [];
    foreach ($bundle['entries'] ?? [] as $entry) $byPerson[self::personKey($entry)][] = $entry;

    $active = array_values(array_filter($bundle['payments'] ?? [], fn($p) => empty($p['cancelledAt'])));
    $paidBy = [];
    $paymentsBy = [];
    $targetedBy = [];
    $generalBy = [];
    foreach ($active as $payment) {
      foreach ($payment['allocations'] ?? [] as $a) {
        $key = self::text($a['person'] ?? '');
        $amount = self::cents($a['amountCents'] ?? 0);
        $paidBy[$key] = ($paidBy[$key] ?? 0) + $amount;
        $paymentsBy[$key][] = $payment;
        $entryId = (int)($a['entryId'] ?? 0);
        if ($entryId) $targetedBy[$key][$entryId] = ($targetedBy[$key][$entryId] ?? 0) + $amount;
        else $generalBy[$key] = ($generalBy[$key] ?? 0) + $amount;
      }
    }

    $sortKey = function (array $e) use ($sessions): array {
      $s = $sessions[(int)($e['session'] ?? 0)] ?? null;
      return [self::text($s['start'] ?? '') ?: '9999', (int)($e['session'] ?? 0)];
    };
    $people = [];
    foreach ($byPerson as $key => $rows) {
      $key = (string)$key;
      usort($rows, function ($a, $b) use ($sortKey) {
        [$sa, $oa] = $sortKey($a);
        [$sb, $ob] = $sortKey($b);
        if ($sa !== $sb) return $sa < $sb ? -1 : 1;
        if ($oa !== $ob) return $oa - $ob;
        return (int)($a['id'] ?? 0) - (int)($b['id'] ?? 0);
      });
      $departures = [];
      foreach ($rows as $index => $entry) {
        $rank = $index + 1;
        $tariff = self::matchTariff($tariffs, $entry);
        $exempt = (int)($entry['pays'] ?? 1) === 0;
        $price = 0;
        $unpriced = false;
        if ($tariff) $price = self::rankPrice($tariff, $rank);
        else {
          $flat = self::ianseoPrice($bundle['accPrices'] ?? [], $entry);
          if ($flat === null) $unpriced = true;
          else $price = $flat;
        }
        $session = $sessions[(int)($entry['session'] ?? 0)] ?? null;
        $departures[] = [
          'entryId' => (int)($entry['id'] ?? 0),
          'session' => (int)($entry['session'] ?? 0),
          'sessionLabel' => self::text($session['name'] ?? ''),
          'division' => self::text($entry['division'] ?? ''),
          'cls' => self::text($entry['cls'] ?? ''),
          'targetNo' => self::text($entry['targetNo'] ?? ''),
          'rank' => $rank,
          'tariffId' => (string)($tariff['id'] ?? ''),
          'tariffLabel' => (string)($tariff['label'] ?? ''),
          'listPriceCents' => $price,
          'priceCents' => $exempt ? 0 : $price,
          'exempt' => $exempt,
          'unpriced' => $unpriced,
        ];
      }
      // What each départ has received: its own allocations first, then the person's other money in time order.
      $targeted = $targetedBy[$key] ?? [];
      $pool = $generalBy[$key] ?? 0;
      $ownIds = array_flip(array_column($departures, 'entryId'));
      foreach ($targeted as $entryId => $amount) if (!isset($ownIds[$entryId])) $pool += $amount;
      foreach ($departures as &$dep) {
        $own = $targeted[$dep['entryId']] ?? 0;
        $dep['paidCents'] = min($dep['priceCents'], $own);
        $pool += $own - $dep['paidCents'];
      }
      unset($dep);
      foreach ($departures as &$dep) {
        $take = min($pool, $dep['priceCents'] - $dep['paidCents']);
        $dep['paidCents'] += $take;
        $pool -= $take;
      }
      unset($dep);
      $first = $rows[0] ?? [];
      $record = is_array($bundle['persons'][$key] ?? null) ? $bundle['persons'][$key] : [];
      $due = array_sum(array_column($departures, 'priceCents'));
      $paid = $paidBy[$key] ?? 0;
      $balance = $due - $paid;
      foreach ($departures as &$dep) {
        $dep['settled'] = $dep['paidCents'] >= $dep['priceCents'];
        $dep['ianseoPaid'] = $dep['priceCents'] > 0 ? $dep['paidCents'] >= $dep['priceCents'] : ($due > 0 && $balance <= 0);
      }
      unset($dep);
      $allExempt = $departures && count(array_filter($departures, fn($d) => $d['exempt'])) === count($departures);
      $status = $allExempt ? 'exempt' : ($due === 0 ? 'free' : ($balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'due')));
      $documents = is_array($config['documents'] ?? null) ? $config['documents'] : [];
      $checked = is_array($record['documents'] ?? null) ? $record['documents'] : [];
      $missing = array_values(array_map(fn($d) => $d['id'], array_filter($documents, fn($d) => !empty($d['required']) && empty($checked[$d['id']]))));
      $people[] = [
        'key' => $key,
        'code' => self::text($first['code'] ?? ''),
        'firstName' => self::text($first['firstName'] ?? ''),
        'lastName' => self::text($first['lastName'] ?? ''),
        'name' => trim(self::text($first['lastName'] ?? '') . ' ' . self::text($first['firstName'] ?? '')),
        'club' => ['code' => self::text($first['clubCode'] ?? ''), 'name' => self::text($first['clubName'] ?? '')],
        'entryIds' => array_column($departures, 'entryId'),
        'departures' => $departures,
        'dueCents' => $due,
        'paidCents' => $paid,
        'balanceCents' => $balance,
        'status' => $status,
        'settled' => $status !== 'due' && $status !== 'partial',
        'unpriced' => (bool)array_filter($departures, fn($d) => $d['unpriced']),
        'checkedIn' => !empty($record['checkedInAt']) || (bool)array_filter($departures, fn($d) => isset($accredited[$d['entryId']])),
        'checkedInAt' => (string)($record['checkedInAt'] ?? ''),
        'note' => self::text($record['note'] ?? ''),
        'ianseoStatus' => max(0, ...array_map(fn($e) => (int)($e['ianseoStatus'] ?? 0), $rows)),
        'documents' => (object)$checked,
        'missingDocuments' => $missing,
        'documentsOk' => !$missing,
      ];
    }
    usort($people, fn($a, $b) => self::localeCompare($a['name'], $b['name']) ?: strcmp($a['key'], $b['key']));

    $clubs = [];
    foreach ($people as $person) {
      $code = $person['club']['code'] !== '' ? $person['club']['code'] : '—';
      $clubs[$code] ??= ['code' => $code, 'name' => $person['club']['name'] ?: $code, 'people' => [], 'dueCents' => 0, 'paidCents' => 0, 'creditCents' => 0, 'checkedIn' => 0];
      $clubs[$code]['people'][] = $person['key'];
      $clubs[$code]['dueCents'] += $person['dueCents'];
      $clubs[$code]['paidCents'] += $person['paidCents'];
      if ($person['checkedIn']) $clubs[$code]['checkedIn']++;
    }
    foreach ($active as $payment) {
      if (($payment['payer']['kind'] ?? '') !== 'club') continue;
      $allocated = array_sum(array_map(fn($a) => self::cents($a['amountCents'] ?? 0), $payment['allocations'] ?? []));
      $credit = self::cents($payment['amountCents'] ?? 0) - $allocated;
      $code = self::text($payment['payer']['key'] ?? '') ?: '—';
      if (isset($clubs[$code]) && $credit > 0) $clubs[$code]['creditCents'] += $credit;
    }
    $settledByKey = array_column($people, 'settled', 'key');
    $clubList = array_values(array_map(fn($c) => $c + [
      'balanceCents' => $c['dueCents'] - $c['paidCents'] - $c['creditCents'],
      'settled' => !in_array(false, array_map(fn($k) => $settledByKey[$k], $c['people']), true),
    ], $clubs));
    usort($clubList, fn($a, $b) => self::localeCompare($a['name'], $b['name']));

    $byMethod = array_fill_keys(self::PAYMENT_METHODS, 0);
    foreach ($active as $payment) {
      $method = in_array($payment['method'] ?? '', self::PAYMENT_METHODS, true) ? $payment['method'] : 'other';
      $byMethod[$method] += self::cents($payment['amountCents'] ?? 0);
    }
    return [
      'people' => $people,
      'clubs' => $clubList,
      'totals' => [
        'people' => count($people),
        'checkedIn' => count(array_filter($people, fn($p) => $p['checkedIn'])),
        'dueCents' => array_sum(array_column($people, 'dueCents')),
        'collectedCents' => array_sum(array_map(fn($p) => self::cents($p['amountCents'] ?? 0), $active)),
        'outstandingCents' => array_sum(array_map(fn($p) => max(0, $p['balanceCents']), $people)),
        'unpriced' => count(array_filter($people, fn($p) => $p['unpriced'])),
        'byMethod' => $byMethod,
      ],
    ];
  }

  /** Entry ids whose Ianseo "paid" mark must change between two ledgers (ianseoPaymentChanges): one mark per départ. */
  public static function paymentChanges(array $before, array $after): array
  {
    $was = [];
    foreach ($before['people'] as $person) foreach ($person['departures'] as $dep) $was[$dep['entryId']] = !empty($dep['ianseoPaid']);
    $paid = [];
    $unpaid = [];
    foreach ($after['people'] as $person) {
      foreach ($person['departures'] as $dep) {
        $now = !empty($dep['ianseoPaid']);
        $previous = $was[$dep['entryId']] ?? false;
        if ($now && !$previous) $paid[] = $dep['entryId'];
        if (!$now && $previous) $unpaid[] = $dep['entryId'];
      }
    }
    return ['paid' => $paid, 'unpaid' => $unpaid];
  }
}
