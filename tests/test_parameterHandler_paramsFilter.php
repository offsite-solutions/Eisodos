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
  
  $_GET = ['dropme' => 'x', 'drop_this' => 'x', 'wildexact' => 'w', 'exactfirst' => 'e', 'exactother' => 'o',
    'num' => 'abc', 'abx' => 'p', 'free' => 'f'];
  $_REQUEST = $_GET;
  
  try {
    Eisodos::getInstance()->init(
      [
        __DIR__,
        'test_parameterHandler_paramsFilter'
      ]
    );
    
    Eisodos::$render->start(
      ['configType' => Eisodos::$configLoader::CONFIG_TYPE_INI],
      [],
      [],
      ''
    );
    
    $ph = Eisodos::$parameterHandler;
    check('exact exclude', $ph->getParam('dropme') === '');
    check('wildcard exclude', $ph->getParam('drop_this') === '');
    check('earlier wildcard beats later exact rule', $ph->getParam('wildexact') === 'w');
    check('earlier exact rule beats later wildcard', $ph->getParam('exactfirst') === '');
    check('later wildcard still matches other names', $ph->getParam('exactother') === 'o');
    check('type check falls back to default', $ph->getParam('num') === '0');
    check('only the first * is removed from the prefix', $ph->getParam('abx') === 'p');
    check('parameter without rule', $ph->getParam('free') === 'f');
    
  } catch (Throwable $e) {
    $failures++;
    print('FAIL exception: ' . $e->getMessage() . "\n");
  }
  
  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
