<?php /** @noinspection DuplicatedCode SpellCheckingInspection PhpUnusedFunctionInspection NotOptimalIfConditionsInspection */
  
  namespace Eisodos;
  
  use Composer\InstalledVersions;
  use Eisodos\Abstracts\Singleton;
  use Exception;
  
  /*
   * TODO: (low) config file editor
   * TODO: (critical) same handling of INI type's (T,"true",F,"false",empty) and JSON type's (true,false,null) values
   * TODO: (normal) implement config cache
   */
  
  /**
   * Fills up parameters from configuration files
   * Files can be in classic INI files with sections or in JSON format
   *
   * @package Eisodos
   */
  final class ConfigLoader extends Singleton {
    
    public const int CONFIG_TYPE_INI = 0;
    public const int CONFIG_TYPE_JSON = 1;
    
    /**
     * @var string $_activeVersionsString List of active versions
     */
    private string $_activeVersionsString = '';
    
    /**
     * @var array $_configCache Multidimensional array cache for faster loading [configFile][section][key]=value
     */
    private array $_configCache = [];
    private ?array $_blacklistCache = null;   // blacklisted parameter names of the installed packages, per process
    
    /**
     * @var string $_environment Environment prefix for config files
     */
    private string $_environment = '';
    
    /**
     * @var string $_configPath Config file's path
     */
    private string $_configPath = '';
    
    /**
     * @var int $_configType Format of configurations file
     */
    private int $_configType = self::CONFIG_TYPE_INI;
    
    /**
     * @var array
     * @noinspection PhpGetterAndSetterCanBeReplacedWithPropertyHooksInspection
     */
    private array $_activeVersions;
    
    /**
     * ConfigLoader initializer
     * @param array $options_ =[
     *     'configPath' => './config', // Configuration file's path
     *     'configType' => ConfigLoader::CONFIG_TYPE_INI,
     *     'environment' => '',        // environment variable
     *     'overwrites' => [
     *             $anykey => ''
     *         ]                       // Configuration value overwrites
     *     ] Config options
     * @return void
     */
    public function init(
      array $options_ = []
    ): void {
      Eisodos::$logger->trace('BEGIN', $this);
      
      // ConfigPath can be overwritten by environment variable EISODOS_CONFIG_PATH
      if (getenv('EISODOS_CONFIG_PATH')) {
        $this->_configPath = getenv('EISODOS_CONFIG_PATH');
      } else {
        // setting default config options values
        $this->_configPath = Eisodos::$utils->safe_array_value(
          $options_,
          'configPath',
          Eisodos::$parameterHandler->getParam('_applicationDir') . '/config'
        );
      }
      $this->_configType = Eisodos::$utils->safe_array_value($options_, 'configType', self::CONFIG_TYPE_INI);
      
      // setting environment variable
      // it must be
      //      {configPath}/environment file
      //   or {applicationName}_ENVIRONMENT environment variable
      //   or it can be set by in config options
      if (file_exists($this->_configPath . '/environment')) {
        $this->_environment = trim(file_get_contents($this->_configPath . '/environment')) . '-';
      } elseif (array_key_exists('environment', $options_)) {
        $this->_environment = $options_['environment'] . '-';
      } else {
        $environment = getenv(Eisodos::$applicationName . '_ENVIRONMENT');
        if ($environment === false || $environment === '') {
          $this->_environment = '';
        } else {
          $this->_environment = '-' . $environment;
        }
      }
      
      // add to global variables, cutting down the '-' sign
      Eisodos::$parameterHandler->setParam('_environment', substr($this->_environment, -1), false, false, 'eisodos::configLoader');
      
      if (!file_exists(
        $this->_configPath . '/' . $this->_environment .
        Eisodos::$applicationName . $this->_getExtension()
      )) {
        die(
          'ConfigPath(' . $this->_configPath . ') or AppName(' .
          Eisodos::$applicationName .
          ') not set or invalid! (' .
          $this->_configPath . '/' . $this->_environment .
          Eisodos::$applicationName .
          $this->_getExtension() .
          ') Could not initialize application!'
        );
      }
      
      // loading environments
      $this->_loadAndSetEnvironmentValues();
      
      // loading configuration
      $this->_loadMainConfiguration(
        array_key_exists('overwrites', $options_) ? $options_['overwrites'] : []
      );
      
      // reinit logger
      Eisodos::$logger->setDebugLevels(NULL);
      Eisodos::$logger->setDebugOutputs([]);
      
      Eisodos::$logger->trace('END', $this);
    }
    
    /**
     * Sets the desired extension by config type
     * @return string
     */
    private function _getExtension(): string {
      if ($this->_configType === self::CONFIG_TYPE_INI) {
        return '.conf';
      }
      
      return '.json';
    }
    
    /**
     * Loading environment section of config file
     */
    private function _loadAndSetEnvironmentValues(): void {
      $L = array();
      $this->_readSection('Env', $L);
      foreach ($L as $key => $val) {
        if (!putenv($key . '=' . $val)) {
          Eisodos::$logger->debug('PutEnv failed (' . $key . '=' . $val . ')');
        }
      }
    }
    
    /**
     * Loads configuration file values to an array
     * @param string $section_ Section
     * @param array &$array_ Array of options
     * @param string $configFile_ Configuration file's name
     * @return string|bool
     */
    private function _readSection(string $section_, array &$array_ = array(), string $configFile_ = ''): string|bool {
      if ($section_ === '') {
        return false;
      }
      
      $section_ = strtolower($section_);
      $comment = '#';
      $group = '';
      
      $extension = $this->_getExtension();
      
      /*
         trying to find config file differentiated by the environment
         if no configFile given, it must be in a form {configPath}/{environment}-{applicationName}.ini|json
         if configFile set, it must be:
              {configFile} if absolute path was given
           or {configPath}/{environment}-{configFile}
           or {configPath}/{configFile}
      */
      if ($configFile_ === '') {
        $configFile = $this->_configPath . DIRECTORY_SEPARATOR . $this->_environment . Eisodos::$applicationName . $extension;
      } elseif (file_exists($configFile_)) {
        $configFile = $configFile_;
      } elseif (file_exists($this->_configPath . DIRECTORY_SEPARATOR . $this->_environment . $configFile_)) {
        $configFile = $this->_configPath . DIRECTORY_SEPARATOR . $this->_environment . $configFile_;
      } elseif (file_exists($this->_configPath . DIRECTORY_SEPARATOR . $configFile_)) {
        $configFile = $this->_configPath . DIRECTORY_SEPARATOR . $configFile_;
      } else {
        return false;
      }
      
      // check if config file already in the cache
      if (array_key_exists($configFile, $this->_configCache)
        && array_key_exists($section_, $this->_configCache[$configFile])) {
        $array_ = $this->_configCache[$configFile][$section_];
      }
      
      if ($this->_configType === self::CONFIG_TYPE_INI) {
        $fp = fopen($configFile, 'rb');
        while (!@feof($fp)) {
          $line = trim(@fgets($fp));
          // skipping commented or empty lines
          if ($line && $line[0] !== $comment) {
            // section pattern [section]
            if (preg_match('/^\[.*]$/', $line)) {
              $group = strtolower(substr($line, 1, -1));
            } else {
              // parse key=value pair
              $pieces = explode('=', $line, 2);
              $option = strtolower($pieces[0]);
              if (count($pieces) > 1) {
                $value = trim($pieces[1], '" ');
              } else {
                $value = '';
              }
              // push section into the cache
              $this->_configCache[$configFile][$group][$option] = $value;
            }
          }
        }
        fclose($fp);
        
        // read values from the cache
        if (array_key_exists($configFile, $this->_configCache)
          && is_array($this->_configCache[$configFile])
          && array_key_exists($section_, $this->_configCache[$configFile])) {
          $array_ = $this->_configCache[$configFile][$section_];
        }
      } else {
        try {
          // loads file directly into the config cache
          $this->_configCache[$configFile] = array_change_key_case(
            json_decode(file_get_contents($configFile), true, 512, JSON_THROW_ON_ERROR)
          );
          // read section from config cache
          if (array_key_exists($section_, $this->_configCache[$configFile])) {
            $array_ = $array_ = $this->_configCache[$configFile][$section_];
          }
        } catch (Exception) {
        }
      }
      
      $source = basename($configFile) . ':' . $section_;
      $listOfConfigFiles = Eisodos::$parameterHandler->getParam('ConfigFiles');
      Eisodos::$parameterHandler->setParam(
        'ConfigFiles', $listOfConfigFiles . ($listOfConfigFiles === '' ? '' : ';') . $source, false, false, 'eisodos::configLoader');
      
      return $source;
    }
    
    // Public functions
    
    /**
     * Loads basic configuration
     * @param array $configOverwrites_
     */
    private function _loadMainConfiguration(array $configOverwrites_ = array()): void {
      Eisodos::$logger->trace('BEGIN', $this);
      
      $PreInclude = array();
      $PostInclude = array();
      
      // loading config files set in [PreInclude] section
      $this->_readSection('PreInclude', $PreInclude);
      foreach ($PreInclude as $v) {
        $x = explode(':', $v);
        if (count($x) > 1 && $x[1] !== '') {
          $this->importConfigSection($x[1], $x[0]);
        }
      }
      
      // loading config values from ini 'config' section
      $this->importConfigSection('config');
      
      // version handling for templateEngine
      $Versions = array();
      $this->_readSection('Versions', $Versions);
      $this->_activeVersionsString = Eisodos::$utils->safe_array_value($Versions, 'activeversions');
      Eisodos::$parameterHandler->setParam(
        'TemplateVersionAlert',
        Eisodos::$utils->safe_array_value($Versions, 'templateversionalert'),
        false,
        false,
        'eisodos::configLoader'
      );
      
      // loading version sections in reverse order
      foreach (array_reverse(explode(',', $this->_activeVersionsString), true) as $v) {
        if ($v !== '') {
          $this->importConfigSection($v);
        }
      }
      
      // loading config files set in [PostInclude] section
      $this->_readSection('PostInclude', $PostInclude);
      foreach ($PostInclude as $v) {
        $x = explode(':', $v);
        if (count($x) > 1 && $x[1] !== '') {
          $this->importConfigSection($x[1], $x[0]);
        }
      }
      
      // overwrite config values set in constructor
      foreach ($configOverwrites_ as $key => $value) {
        Eisodos::$parameterHandler->setParam($key, $value, false, false, 'ConfigOverwrite');
      }
      
      Eisodos::$logger->trace('END', $this);
    }
    
    /**
     * Loads configuration file's section to the parameters array
     * @param string $section_ Section of the configuration file [SECTION_NAME]
     * @param string $configFile_ Configuration file's name
     * @param bool $addToParameters_ If true, read section keyes will be added to the global parameter list
     * @return array Read and parsed key-value pairs
     */
    public
    function importConfigSection(string $section_, string $configFile_ = '', bool $addToParameters_ = true): array {
      $L = array();
      $source = $this->_readSection($section_, $L, $configFile_);
      foreach ($L as $key => $val) {
        // add imported key values to the parameterHandler by replacing variables in the values
        $val = (str_contains($val, '$') ? Eisodos::$templateEngine->replaceParamInString($val) : $val);
        // a leading . (readonly) or - (readonly and secret) is handled by setParam
        if ($addToParameters_) {
          Eisodos::$parameterHandler->setParam(
            $key,
            $val,
            false,
            false,
            $source
          );
        }
        $L[$key] = $val;
      }
      
      return $L;
    }
    
    public
    function initVersioning($developerVersion_): void {
      if ($developerVersion_ !== '') {
        $this->importConfigSection(
          $developerVersion_
        );                                 // [devversion] config szekcio beolvasasa
        $this->_activeVersionsString = $developerVersion_ . ($this->_activeVersionsString === '' ? '' : ',') . $this->_activeVersionsString;  // hozzafuzes az activeversionhoz
      }
      $this->_activeVersionsString .= ',';
      
      $this->_activeVersions = explode(',', $this->_activeVersionsString);
      
      // _activeVersions array contains the version prefixes, ex: v3., v2., empty
      Eisodos::$parameterHandler->setParam('AppVersion', $this->_activeVersions[0], false, false, 'eisodos::configLoader');
      foreach ($this->_activeVersions as &$row) {
        if ($row) {
          $row .= '.';
        }
      }
    }
    
    public
    function loadParameterFilters(&$parameterFilters_): void {
      $parameterFilterFilename = '';
      if (file_exists(
        $this->_configPath .
        DIRECTORY_SEPARATOR .
        $this->_environment .
        Eisodos::$applicationName .
        '.params'
      )) {
        $parameterFilterFilename = $this->_configPath . DIRECTORY_SEPARATOR . $this->_environment . Eisodos::$applicationName . '.params';
      } elseif (file_exists($this->_configPath . DIRECTORY_SEPARATOR . Eisodos::$applicationName . '.params')) {
        $parameterFilterFilename = $this->_configPath . DIRECTORY_SEPARATOR . Eisodos::$applicationName . '.params';
      }
      
      if ($parameterFilterFilename !== '') {
        $parameterFilters_ = explode("\n", file_get_contents($parameterFilterFilename));
      }
    }

    /**
     * Collects the parameter names a visitor can not set, from the .blacklisted-params file of the framework
     * and of every installed offsite-solutions/* package (<install path>/src/.blacklisted-params)
     * @param array|null $packagePaths_ Package name => install path; null = installed packages from Composer
     * @return array Lowercased entry (prefixes keep the trailing *) => package name; the first package wins
     */
    public function loadBlacklistedParams(?array $packagePaths_ = null): array {
      if ($packagePaths_ === null && $this->_blacklistCache !== null) {
        return $this->_blacklistCache;
      }
      $discovered = $packagePaths_ === null;
      if ($discovered) {
        $packagePaths_ = [];
        if (class_exists(InstalledVersions::class)) {
          foreach (InstalledVersions::getInstalledPackages() as $package) {
            if (str_starts_with($package, 'offsite-solutions/') && $package !== 'offsite-solutions/eisodos') {
              $packagePaths_[$package] = (string)InstalledVersions::getInstallPath($package);
            }
          }
        }
      }

      $files = ['offsite-solutions/eisodos' => dirname(__DIR__) . DIRECTORY_SEPARATOR . '.blacklisted-params'];
      foreach ($packagePaths_ as $package => $path) {
        $files[$package] ??= $path . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . '.blacklisted-params';
      }

      $blacklist = [];
      foreach ($files as $package => $file) {
        $lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
        foreach ($lines ?: [] as $line) {
          $line = strtolower(trim($line));
          if ($line !== '' && !str_starts_with($line, '#')) {
            $blacklist[$line] ??= $package;
          }
        }
      }
      if ($discovered) {
        $this->_blacklistCache = $blacklist;
      }

      return $blacklist;
    }
    
    public
    function getActiveVersions(): array {
      return $this->_activeVersions;
    }
  }