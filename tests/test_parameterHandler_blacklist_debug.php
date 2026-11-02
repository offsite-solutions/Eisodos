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
  
  $logFile = __DIR__ . '/logs/test_parameterHandler_blacklist_debug.log';
  @unlink($logFile);
  
  // the debug level comes from the URL, after the request is filtered
  $_GET = ['debug_DebugLevel' => 'debug', 'savepagetodisk' => 'secret-value-77', 'savefilename' => 'g'];
  $_POST = ['savefilename' => 'p'];
  $_REQUEST = array_merge($_GET, $_POST);
  
  try {
    Eisodos::getInstance()->init(
      [
        __DIR__,
        'test_parameterHandler_blacklist_debug'
      ]
    );
    
    Eisodos::$render->start(
      ['configType' => Eisodos::$configLoader::CONFIG_TYPE_INI],
      [],
      [],
      ''
    );
    
    $log = (string)@file_get_contents($logFile);
    check('entry visible with URL debug level',
      str_contains($log, 'Blacklisted parameter dropped: savepagetodisk (get, offsite-solutions/eisodos)'));
    check('value never logged', !str_contains($log, 'secret-value-77'));
    check('one line per source',
      substr_count($log, 'dropped: savefilename (get,') === 1 && substr_count($log, 'dropped: savefilename (post,') === 1);
    
    $size = strlen($log);
    Eisodos::$parameterHandler->flushBlacklistLog();
    clearstatcache();
    check('flush is one-shot', strlen((string)@file_get_contents($logFile)) === $size);
    
  } catch (Throwable $e) {
    $failures++;
    print('FAIL exception: ' . $e->getMessage() . "\n");
  }
  
  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
