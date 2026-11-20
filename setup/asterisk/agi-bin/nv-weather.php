#!/usr/bin/php -q
<?php
 ob_implicit_flush(false); 
 error_reporting(0); 
 set_time_limit(300); 

//   Nerd Vittles Weather, (c) Copyright Ward Mundy, 2006. All rights reserved.

//-------- NO CAMBIE NADA POR ENCIMA DE ESTA LÍNEA ----------------

 $debug = 0; 
 $newlogeachdebug = 1;
 $emaildebuglog = 0;
 $email = "yourname@yourdomain" ;

//-------- NO CAMBIE NADA POR DEBAJO DE ESTA LÍNEA ----------------

$log = "/var/log/asterisk/nv-weather.txt" ;
if ($debug and $newlogeachdebug) :
 if (file_exists($log)) :
  unlink($log) ;
 endif ;
endif ;

 $stdlog = @fopen($log, 'a'); 
 $stdin = fopen('php://stdin', 'r'); 
 $stdout = fopen( 'php://stdout', 'w' ); 

if ($debug) :
  fputs($stdlog, "Nerd Vittles Weather (c) Copyright 2006, Ward Mundy. All Rights Reserved.\n\n" . date("F j, Y - H:i:s") . "  *** New session ***\n\n" ); 
endif ;

function read() {  
 global $stdin;  
 $input = str_replace("\n", "", fgets($stdin, 4096));  
 dlog("read: $input\n");  
 return $input;  
}  

function write($line) {  
 dlog("write: $line\n");  
 echo $line."\n";  
}  

function dlog($line) { 
 global $debug, $stdlog; 
 if ($debug && $stdlog) fputs($stdlog, $line); 
} 

function execute_agi( $command ) 
{ 
GLOBAL $stdin, $stdout, $stdlog, $debug; 
 
fputs( $stdout, $command . "\n" ); 
fflush( $stdout ); 
if ($debug) 
fputs( $stdlog, $command . "\n" ); 
 
$resp = fgets( $stdin, 4096 ); 
 
if ($debug) 
fputs( $stdlog, $resp ); 
 
if ( preg_match("/^([0-9]{1,3}) (.*)/", $resp, $matches) )  
{ 
if (preg_match('/result=([-0-9a-zA-Z]*)(.*)/', $matches[2], $match))  
{ 
$arr['code'] = $matches[1]; 
$arr['result'] = $match[1]; 
if (isset($match[3]) && $match[3]) 
$arr['data'] = $match[3]; 
return $arr; 
}  
else  
{ 
if ($debug) 
fputs( $stdlog, "Couldn't figure out returned string, Returning code=$matches[1] result=0\n" );  
$arr['code'] = $matches[1]; 
$arr['result'] = 0; 
return $arr; 
} 
}  
else  
{ 
if ($debug) 
fputs( $stdlog, "Could not process string, Returning -1\n" ); 
$arr['code'] = -1; 
$arr['result'] = -1; 
return $arr; 
} 
}  

// ------ Aquí comienza la ejecución del código
// analizar las cabeceras AGI en un arreglo  
//while ($env=read()) {  
// $s = split(": ",$env);  
// $agi[str_replace("agi_","",$s0)] = trim($s1); 
// if (($env == "") || ($env == "\n")) {  
//   break;  
// }  
//}  

while ( !feof($stdin) )
{
$temp = fgets( $stdin );
if ($temp === FALSE) break;

if ($debug)
fputs( $stdlog, $temp );

// Quitar los caracteres de nueva línea
$temp = str_replace( "\n", "", $temp );

if ( $temp == "" )
{
break;
}
$s = explode( ":", $temp, 2 );
$agivar[$s[0]] = isset($s[1]) ? trim( $s[1] ) : '';
}

$airportcode = isset($_SERVER["argv"][1]) ? (string)$_SERVER["argv"][1] : '';

if ($debug) :
fputs($stdlog, "Airport Code: " . $airportcode . "\n" );
endif ;

// Los fallos no deben escribir nada en stdout salvo comandos AGI: registrarlos en el log y
// devolver un TMPWAVE vacío para que el dialplan pueda continuar la llamada.
function nv_weather_fail($msg)
{
    global $stdin, $stdout, $stdlog;
    error_log("nv-weather: $msg");
    execute_agi("SET VARIABLE TMPWAVE \"\"");
    fclose($stdin);
    fclose($stdout);
    if ($stdlog) fclose($stdlog);
    exit(0);
}

if (!preg_match('/^[A-Za-z0-9]{3,4}$/', $airportcode)) {
    nv_weather_fail("invalid airport code");
}
$flite = '/usr/bin/flite';
if (!is_executable($flite)) {
    nv_weather_fail("$flite is not installed");
}
if (!is_dir('/var/lib/asterisk/sounds/tts')) {
    nv_weather_fail("/var/lib/asterisk/sounds/tts does not exist");
}

$token = bin2hex(random_bytes(16));
$tmpwave = "/var/lib/asterisk/sounds/tts/tts-$token.wav" ;
$ctx = stream_context_create(array('http' => array('timeout' => 10)));
$value = @file_get_contents("http://pdaweather.org/text.php?city=".rawurlencode($airportcode), FALSE, $ctx);
if ($value === FALSE || trim($value) === '') {
    nv_weather_fail("unable to fetch the weather report");
}

$tmptext = tempnam(sys_get_temp_dir(), 'tts-');
if ($tmptext === FALSE || file_put_contents($tmptext, $value) === FALSE) {
    nv_weather_fail("unable to write a temporary text file");
}

$output = array();
$retcode2 = 0;
exec(escapeshellarg($flite)." -f ".escapeshellarg($tmptext)." -o ".escapeshellarg($tmpwave), $output, $retcode2);

unlink($tmptext);
if ($retcode2 != 0 || !file_exists($tmpwave)) {
    nv_weather_fail("flite failed with code $retcode2");
}

$tmpwave = "tts/tts-$token" ;

execute_agi("SET VARIABLE TMPWAVE $tmpwave");

if ($emaildebuglog) :
 exec("mime-construct --to ".escapeshellarg($email)." --subject " . escapeshellarg("Nerd Vittles Weather Session Log") . " --attachment ".escapeshellarg($log)." --type text/plain --file ".escapeshellarg($log)) ;
endif ;


// limpiar los manejadores de archivo, etc.  
fclose($stdin);  
fclose($stdout);
if ($stdlog) fclose($stdlog);  
exit;   
  
?>

