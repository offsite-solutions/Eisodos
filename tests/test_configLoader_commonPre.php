<?php
  
  // The shipped common_pre_* files: every key the framework reads is present, and the .conf and .json pairs match
  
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
  
  // same rules as ConfigLoader::_readSection() for INI files
  function readIniSection(string $file_, string $section_): array {
    $result = [];
    $group = '';
    foreach (file($file_, FILE_IGNORE_NEW_LINES) as $line) {
      $line = trim($line);
      if ($line === '' || $line[0] === '#') {
        continue;
      }
      if (preg_match('/^\[.*]$/', $line)) {
        $group = strtolower(substr($line, 1, -1));
      } elseif ($group === $section_) {
        $pieces = explode('=', $line, 2);
        $result[strtolower($pieces[0])] = count($pieces) > 1 ? trim($pieces[1], '" ') : '';
      }
    }
    
    return $result;
  }
  
  // config keys the framework and SQLParser read (readonly marks are checked separately)
  $required = [
    'templatedir', 'allowadmin', 'enabletemplateabs', 'enableparamcallback', 'commentmark', 'disablecurlybracesreplace',
    'debugurlprefix', 'debugrequestlog', 'debuglevel', 'debugtofile', 'debugtourl',
    'erroroutput', 'errorlog', 'errormailsubject', 'errorincludeconfigtolog', 'maillog',
    'langs', 'langidfile', 'userlangidfile', 'multilang', 'translatelanguagetags', 'deflang', 'deftemplatelang',
    'collectlangids', 'collectlangidsraw', 'showlangids', 'showmissinglangids', 'langfromheader', 'langheader',
    'collectparamstofile', 'debugmissingparams', 'triminputparams', 'trimtrailingper',
    'loopcount', 'alwaysnocache', 'showmissingtemplate', 'includestatistic',
    'cookie_domain', 'cookie_path', 'cookie_secure', 'cookie_httponly', 'cookie_samesite', 'rawcookies',
    'titlestring', 'titlecapitalstring', 'titlereplace', 'titlecut', 'titleconcat', 'titleemptyhu', 'titleemptyen',
    'descriptionstring', 'descriptionreplace', 'sanitizeinputparams', 'disableinputreferences',
    'enableinlinesql', 'sqlalert',
  ];
  // keys that must be readonly in every environment
  $readonly = ['allowadmin', 'enabletemplateabs', 'enableparamcallback', 'debugurlprefix', 'debugrequestlog', 'debuglevel',
    'erroroutput', 'errorlog', 'collectparamstofile'];
  
  $dir = __DIR__ . '/../src/Eisodos/config/';
  foreach (['dev', 'test', 'live'] as $env) {
    $conf = readIniSection($dir . 'common_pre_' . $env . '.conf', 'config');
    $bare = array_map(fn($k) => ltrim($k, '.-'), array_keys($conf));
    $missing = array_diff($required, $bare);
    check($env . ': every key the code reads is present', $missing === [], implode(', ', $missing));
    $notReadonly = array_filter($readonly, fn($k) => !array_key_exists('.' . $k, $conf));
    check($env . ': readonly marks', $notReadonly === [], implode(', ', $notReadonly));
    
    if (!is_file($dir . 'common_pre_' . $env . '.json')) {
      check($env . ': json exists', false);
      continue;
    }
    $json = array_change_key_case(json_decode(file_get_contents($dir . 'common_pre_' . $env . '.json'), true, 512, JSON_THROW_ON_ERROR));
    $json = array_change_key_case($json['config'] ?? []);
    check($env . ': json values are strings', array_filter($json, fn($v) => !is_string($v)) === []);
    $diff = array_merge(array_diff_assoc($conf, $json), array_diff_assoc($json, $conf));
    check($env . ': conf and json match', $diff === [], json_encode($diff));
  }
  
  print($failures === 0 ? "ALL PASS\n" : $failures . " FAILURE(S)\n");
  exit($failures === 0 ? 0 : 1);
