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
    $newRequest = function (string $environment_, int $configType_ = 0) use ($cl, $paramsProperty, $configCacheProperty, $ph, $params0): void {
      $paramsProperty->setValue($ph, $params0);
      $configCacheProperty->setValue($cl, []);
      putenv('eisodos_cache_test_env');
      $cl->init(['configType' => $configType_, 'environment' => $environment_]);
    };
    // files changed in the last seconds are not cached (they may be in the middle of a write)
    $settle = function (): void {
      foreach (glob(__DIR__ . '/config/*-test_configLoader_cache.*') as $file) {
        touch($file, time() - 10);
      }
      touch(__DIR__ . '/config', time() - 10);
      clearstatcache();
    };
    $optional = __DIR__ . '/config/cache-optional.conf';
    @unlink($optional);
    putenv('EISODOS_CACHE_TEST_X=first');
    $settle();
    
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
    check('cache dir is private', (fileperms(dirname($cacheFile)) & 0077) === 0);
    
    // a config file replaced by rename (deploy, ConfigMap update, rsync) is read again
    $main = __DIR__ . '/config/uat-test_configLoader_cache.conf';
    copy($main, $main . '.new');
    touch($main . '.new', time() - 5);
    rename($main . '.new', $main);
    clearstatcache();
    $newRequest('uat');
    check('changed file invalidates the cache', !$cl->isLoadedFromCache());
    $settle();
    $newRequest('uat');
    $newRequest('uat');
    check('rebuilt cache is used', $cl->isLoadedFromCache());
    
    // a file modified just now is not cached
    copy($main, $main . '.new');
    rename($main . '.new', $main);
    clearstatcache();
    $newRequest('uat');
    $newRequest('uat');
    check('freshly modified file is not cached', !$cl->isLoadedFromCache());
    $settle();
    $newRequest('uat');
    $newRequest('uat');
    check('settled file is cached again', $cl->isLoadedFromCache());
    
    // an include that was missing is picked up once it exists
    file_put_contents($optional, "[Config]\nOptionalValue=present\n");
    touch($optional, time() - 10);
    clearstatcache();
    $newRequest('uat');
    check('new include file invalidates the cache', !$cl->isLoadedFromCache() && $ph->getParam('OptionalValue') === 'present');
    $newRequest('uat');
    unlink($optional);
    clearstatcache();
    $newRequest('uat');
    check('removed include file invalidates the cache', !$cl->isLoadedFromCache() && $ph->getParam('OptionalValue') === '');
    
    // an $env_ value is checked, so a different process environment is not served stale values
    $settle();
    $newRequest('uat');
    $newRequest('uat');
    check('env reference cached', $cl->isLoadedFromCache() && $ph->getParam('EnvRef') === 'first');
    putenv('EISODOS_CACHE_TEST_X=second');
    $newRequest('uat');
    check('changed env value invalidates the cache', !$cl->isLoadedFromCache() && $ph->getParam('EnvRef') === 'second');
    
    // a symlink in place of the cache file is never included
    $newRequest('uat');
    $cacheFile = $cl->getConfigCacheFile();
    $decoy = dirname($cacheFile) . '/decoy.php';
    file_put_contents($decoy, '<?php return [];');
    chmod($decoy, 0600);
    unlink($cacheFile);
    symlink($decoy, $cacheFile);
    $newRequest('uat');
    check('symlinked cache file is ignored', !$cl->isLoadedFromCache());
    @unlink($cacheFile);
    @unlink($decoy);
    
    // JSON config with nested values in a section that is never imported
    $newRequest('uat', $cl::CONFIG_TYPE_JSON);
    $newRequest('uat', $cl::CONFIG_TYPE_JSON);
    check('json config cached', $cl->isLoadedFromCache() && $ph->getParam('CacheTest') === 'uat-json');
    
    // dev never caches
    $newRequest('dev');
    check('dev has no cache', $cl->getConfigCacheFile() === '' && !$cl->isLoadedFromCache());
    check('dev value', $ph->getParam('CacheTest') === 'dev-value');
    
    // a per-request value ($https) keeps the config out of the cache
    $newRequest('prod');
    file_put_contents($cl->getConfigCacheFile(), '<?php return [];');
    chmod($cl->getConfigCacheFile(), 0600);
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
