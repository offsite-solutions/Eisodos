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
  
  $_SERVER['SERVER_PORT'] = 80;
  
  try {
    Eisodos::getInstance()->init(
      [
        __DIR__,
        'test_parameterHandler_cookieSecure'
      ]
    );
    
    Eisodos::$render->start(
      ['configType' => Eisodos::$configLoader::CONFIG_TYPE_INI],
      [],
      [],
      ''
    );
    
    $ph = Eisodos::$parameterHandler;
    $secure = fn() => $ph->getCookieParams()['secure'];
    
    // empty Cookie_Secure follows the protocol of the request
    $ph->setParam('COOKIE_SECURE', '', false, false, 'test');
    unset($_SERVER['HTTPS']);
    check('empty on http is not secure', $secure() === false);
    $_SERVER['HTTPS'] = 'on';
    check('empty on https is secure', $secure() === true);
    
    // an explicit value wins
    $ph->setParam('COOKIE_SECURE', 'F', false, false, 'test');
    check('F on https is not secure', $secure() === false);
    unset($_SERVER['HTTPS']);
    $ph->setParam('COOKIE_SECURE', 'T', false, false, 'test');
    check('T on http is secure', $secure() === true);
    
    // a per-domain value overrides the global one
    $_SERVER['HTTP_HOST'] = 'b.example.com';
    $ph->setParam('COOKIE_DOMAIN', 'a.example.com,b.example.com', false, false, 'test');
    $ph->setParam('COOKIE_SECURE.b.example.com', 'F', false, false, 'test');
    check('per-domain F beats global T', $secure() === false);
    
  } catch (Throwable $e) {
    $failures++;
    print('FAIL exception: ' . $e->getMessage() . "\n");
  }
  
  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
