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
    putenv('EISODOS_CONFIG_PATH');
    putenv('EISODOS_CONFIG_CACHE');
    Eisodos::getInstance()->init([__DIR__, 'test_configLoader_cache']);
    $cl = Eisodos::$configLoader;
    $ph = Eisodos::$parameterHandler;
    $params0 = $ph->getParameterArray();
    $paramsProperty = new ReflectionProperty($ph, '_params');
    $configCacheProperty = new ReflectionProperty($cl, '_configCache');
    
    // a new request: the parameters as Eisodos::init() left them, nothing parsed yet
    $newRequest = function (string $environment_) use ($cl, $paramsProperty, $configCacheProperty, $ph, $params0): void {
      $paramsProperty->setValue($ph, $params0);
      $configCacheProperty->setValue($cl, []);
      putenv('eisodos_cache_test_env');
      $cl->init(['configType' => $cl::CONFIG_TYPE_INI, 'environment' => $environment_]);
    };
    
    // first uat request builds the cache
    $newRequest('uat');
    @unlink($cl->getConfigCacheFile());
    $newRequest('uat');
    $cacheFile = $cl->getConfigCacheFile();
    check('uat uses a cache file', $cacheFile !== '');
    check('first request is not from cache', !$cl->isLoadedFromCache());
    check('cache file written', $cacheFile !== '' && is_file($cacheFile));
    check('cache file is private', $cacheFile !== '' && (fileperms($cacheFile) & 0077) === 0);
    $built = $ph->getParameterArray();
    
    // the next request comes from the cache, with the same parameters and environment
    $newRequest('uat');
    check('second request is from cache', $cl->isLoadedFromCache());
    check('same parameters', $ph->getParameterArray() == $built);
    check('config value', $ph->getParam('CacheTest') === 'uat-value');
    check('substituted value', $ph->getParam('AppDirRef') === __DIR__ . '/x');
    // [Env] keys are lowercased by the INI reader, as without the cache
    check('[Env] replayed', getenv('eisodos_cache_test_env') === 'from-env');
    check('dynamic section served', ($cl->importConfigSection('Other', '', false)['dynamic'] ?? '') === 'yes');
    
    // a changed config file is read again
    touch(__DIR__ . '/config/uat-test_configLoader_cache.conf', time() + 5);
    clearstatcache();
    $newRequest('uat');
    check('changed file invalidates the cache', !$cl->isLoadedFromCache());
    $newRequest('uat');
    check('rebuilt cache is used', $cl->isLoadedFromCache());
    
    // dev never caches
    $newRequest('dev');
    check('dev has no cache', $cl->getConfigCacheFile() === '' && !$cl->isLoadedFromCache());
    check('dev value', $ph->getParam('CacheTest') === 'dev-value');
    
    // a per-request value ($https) keeps the config out of the cache
    $newRequest('prod');
    @unlink($cl->getConfigCacheFile());
    $newRequest('prod');
    $newRequest('prod');
    check('per-request variable disables the cache', !$cl->isLoadedFromCache() && !is_file($cl->getConfigCacheFile()));
    
    // EISODOS_CONFIG_CACHE overrides the environment rule
    putenv('EISODOS_CONFIG_CACHE=0');
    $newRequest('uat');
    check('EISODOS_CONFIG_CACHE=0 switches it off', $cl->getConfigCacheFile() === '' && !$cl->isLoadedFromCache());
    putenv('EISODOS_CONFIG_CACHE=1');
    $newRequest('dev');
    $newRequest('dev');
    check('EISODOS_CONFIG_CACHE=1 switches it on', $cl->isLoadedFromCache());
    @unlink($cl->getConfigCacheFile());
    putenv('EISODOS_CONFIG_CACHE');
    
  } catch (Throwable $e) {
    $failures++;
    print('FAIL exception: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine() . "\n");
  }
  
  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
