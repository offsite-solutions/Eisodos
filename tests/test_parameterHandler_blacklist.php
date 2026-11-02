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
  
  // the visitor's request, before the framework reads it
  $_GET = ['mainaddressfoo' => 'g-evil', 'SEQ' => 'g-evil', 'sequence_id' => '42', 'rurl' => '/back',
    'lastactive' => 'x', 'CRC' => '1', 'savepagetodisk' => 'T', 'nosession' => 'T',
    'mainaddressarr' => ['a', 'b'], 'dberror' => 'g', 'maillog' => '/tmp/x'];
  $_POST = ['cgi' => 'p-evil', 'keep_me' => 'ok', 'dberror' => 'p'];
  $_COOKIE = ['allowadmin' => 'c-evil', 'templateabs_x' => 'c-evil', 'editor' => 'T', 'rurl' => 'c-evil', 'nosession' => 'T'];
  $_REQUEST = array_merge($_GET, $_POST, $_COOKIE);
  
  try {
    Eisodos::getInstance()->init(
      [
        __DIR__,
        'test_parameterHandler_blacklist'
      ]
    );
    
    Eisodos::$render->start(
      ['configType' => Eisodos::$configLoader::CONFIG_TYPE_INI],
      [],
      [],
      ''
    );
    
    $ph = Eisodos::$parameterHandler;
    $gone = fn(array $a, string $k) => !array_key_exists($k, $a);
    
    check('prefix dropped from GET', $gone($_GET, 'mainaddressfoo') && $ph->getParam('mainaddressfoo') === '');
    check('case-insensitive exact drop', $gone($_GET, 'SEQ'));
    check('array value dropped', $gone($_GET, 'mainaddressarr') && $ph->getParam('mainaddressarr') === '');
    check('dropped from GET and POST', $gone($_GET, 'dberror') && $gone($_POST, 'dberror'));
    check('dropped from POST', $gone($_POST, 'cgi'));
    check('dropped from COOKIE', $gone($_COOKIE, 'allowadmin') && $gone($_COOKIE, 'templateabs_x'));
    check('dropped from REQUEST',
      $gone($_REQUEST, 'mainaddressfoo') && $gone($_REQUEST, 'cgi') && $gone($_REQUEST, 'templateabs_x'));
    check('cookie can not overwrite config', $ph->getParam('AllowAdmin') === '*', $ph->getParam('AllowAdmin'));
    check('dangerous control key dropped', $gone($_GET, 'savepagetodisk') && $ph->getParam('savepagetodisk') === '');
    check('log file key dropped', $gone($_GET, 'maillog'));
    check('similar name kept', ($_GET['sequence_id'] ?? '') === '42' && $ph->getParam('sequence_id') === '42');
    check('unrelated params kept', $ph->getParam('keep_me') === 'ok' && ($_COOKIE['editor'] ?? '') === 'T');
    check('exact .params rule unlocks', ($_GET['rurl'] ?? '') === '/back' && $ph->getParam('rurl') === '/back');
    check('permanent rule unlocks', ($_GET['nosession'] ?? '') === 'T');
    check('request-only rule keeps the cookie banned', $gone($_COOKIE, 'rurl'));
    check('cookie-storing rule unlocks the cookie', ($_COOKIE['nosession'] ?? '') === 'T');
    check('wildcard rule does not unlock', $gone($_GET, 'mainaddressfoo'));
    check('skip does not unlock', $gone($_GET, 'lastactive'));
    check('exclude does not unlock', $gone($_GET, 'CRC'));
    
  } catch (Throwable $e) {
    $failures++;
    print('FAIL exception: ' . $e->getMessage() . "\n");
  }
  
  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
