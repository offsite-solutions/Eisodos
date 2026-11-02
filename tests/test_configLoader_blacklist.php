<?php

  use Eisodos\Eisodos;

  require_once __DIR__ . '/../vendor/autoload.php'; // Autoload files using Composer autoload

  $failures = 0;

  function check(string $name_, bool $ok_, string $detail_ = ''): void {
    global $failures;
    if ($ok_) {
      print('PASS ' . $name_ . "\n");
    } else {
      $failures++;
      print('FAIL ' . $name_ . ($detail_ === '' ? '' : "\n  " . $detail_) . "\n");
    }
  }

  try {
    Eisodos::getInstance()->init(
      [
        __DIR__,
        'test_configLoader_blacklist'
      ]
    );

    Eisodos::$render->start(
      ['configType' => Eisodos::$configLoader::CONFIG_TYPE_INI],
      [],
      [],
      ''
    );

    $cl = Eisodos::$configLoader;

    // base list and a plugin list
    $bl = $cl->loadBlacklistedParams(['offsite-solutions/fake' => __DIR__ . '/fixtures/blacklist_plugin']);
    check('base entry present', ($bl['savepagetodisk'] ?? '') === 'offsite-solutions/eisodos');
    check('base prefix kept with star', ($bl['env_*'] ?? '') === 'offsite-solutions/eisodos');
    check('plugin entry lowercased', ($bl['plugin_exact'] ?? '') === 'offsite-solutions/fake');
    check('plugin prefix', ($bl['plugin_prefix_*'] ?? '') === 'offsite-solutions/fake');
    check('base wins on duplicate', ($bl['seq'] ?? '') === 'offsite-solutions/eisodos');
    check('no comment or empty keys',
      !array_key_exists('', $bl) && count(array_filter(array_keys($bl), fn($k) => str_starts_with($k, '#'))) === 0);

    // a missing plugin file is not an error
    $missing = $cl->loadBlacklistedParams(['x/y' => '/nonexistent']);
    check('missing plugin file is ignored', ($missing['seq'] ?? '') === 'offsite-solutions/eisodos');

    // Composer discovery: in this repo only the root package (the framework itself) is installed
    check('default discovery finds base once', $cl->loadBlacklistedParams() == $cl->loadBlacklistedParams([]));

    // the base list is free of redundancy
    $lines = array_values(array_filter(
      array_map('trim', file(__DIR__ . '/../src/.blacklisted-params')),
      fn($l) => $l !== '' && !str_starts_with($l, '#')
    ));
    check('base list has no duplicates', count($lines) === count(array_unique(array_map('strtolower', $lines))));
    $covered = [];
    foreach ($lines as $prefix) {
      if (str_ends_with($prefix, '*')) {
        foreach ($lines as $line) {
          if ($line !== $prefix && str_starts_with(strtolower($line), strtolower(substr($prefix, 0, -1)))) {
            $covered[] = $line . ' (' . $prefix . ')';
          }
        }
      }
    }
    check('base list has no entry covered by a prefix', $covered === [], implode(', ', $covered));

  } catch (Throwable $e) {
    $failures++;
    print('FAIL exception: ' . $e->getMessage() . "\n");
  }

  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
