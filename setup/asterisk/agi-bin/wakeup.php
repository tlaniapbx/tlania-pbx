#!/usr/bin/php -q
<?php
{
	// Version 2.0 2008-Jun-25
	// ------------
	// CONFIG Parms
	// ------------
	
	// Si la aplicación tiene problemas, puede registrar en este archivo
	$parm_error_log = '/var/log/asterisk/wakeup.log';
	
	// Poner en 1 para activar el archivo de log (desactivado por defecto: crece con cada
	// llamada de despertador y solo hace falta para diagnosticar un problema)
	$parm_debug_on = 0;
	
	// Aquí se crearán los archivos temporales de las llamadas de despertador
	// (mismo sistema de archivos que $parm_call_dir para que el rename final sea atómico)
	$parm_temp_dir = '/var/spool/asterisk/tmp';
	
	// Aquí se moverán los archivos de las llamadas de despertador al terminar
	$parm_call_dir = '/var/spool/asterisk/outgoing';
	
	// Cuántas veces se intenta la llamada
	$parm_maxretries = 3;
	
	// Cuánto tiempo se mantiene sonando el teléfono
	$parm_waittime = 60;		// Cuánto tiempo se mantiene sonando el teléfono
	
	// Número de segundos entre reintentos
	$parm_retrytime = 60;
	
	// Caller ID de quien hace la llamada de despertador; cámbielo por la extensión que quiera mostrar en el teléfono
	$parm_wakeupcallerid = '"WakeUp" <77>';
	
	
	// Poner en 1 para usar el Canal
	// Poner en 0 para usar el Caller ID; se asume que el Caller ID es solo un número ### o "Nombre Apellido" <##>
	// La gran diferencia es que, al usar el Caller ID, el despertador llamará a CUALQUIER teléfono con ese número de extensión
	// mientras que al usar el Canal solo despertará al canal específico
	$parm_chan_ext = 0;
	
	// Poner en 1 para permitir introducir 700# o 0700 como hora; con menos de 4 dígitos se puede pulsar la tecla #
	// Poner en 0 si se exige introducir 4 dígitos para la hora: 0500 o 1200 o 0000
	$parm_short_entry = 1;
	
	// ----------------------------------------------------
	// Qué aplicación ejecutar cuando se conecta la llamada.  
	$parm_application = 'MusicOnHold';
	$parm_data = '';
	
	// -- Usar esto para la aplicación ANNOY
	//$parm_application = 'AGI';
	//$parm_data = 'wakeconfirm.agi';
	// ----------------------------------------------------
	
	// Qué método usar para introducir la hora
	// 0 método actual, si es después de las 13:00 no pregunta am/pm
	// 1 hora militar, nunca pregunta am/pm
	// 2 pregunta siempre am/pm y solo acepta hasta 1259 como hora
	$parm_prompt_ampm = 2;
	
	// Modo operador: permite a una extensión programar despertadores de otras extensiones
	$parm_operator_mode = 1;

	// Operator Extension
	// Introduzca cualquier extensión a la que se permita usar el modo operador - se usa el Caller ID para validar
	$parm_operator_extensions= array(  0, 15  );

	// La longitud máxima de una extensión al introducirla por el operador
	$parm_operator_ext_len = 4;

	//-------------------
	// END CONFIG PARMS
	//-------------------
	
	GLOBAL	$stdin, $stdout, $stdlog, $result, $parm_debug_on, $parm_test_mode;
	
	// Estos ajustes están en las páginas de la WIKI http://www.voip-info.org
	ob_implicit_flush(false);
	set_time_limit(30);
	error_reporting(0);
	
	$stdin = fopen( 'php://stdin', 'r' );
	$stdout = fopen( 'php://stdout', 'w' );
	
	// Verá un montón de esto: es para desarrollo, o por si cambia algo y
	// quiere escribir en un archivo de log en el directorio TMP
	if ($parm_debug_on)
	{
		$stdlog = @fopen( $parm_error_log, 'a' );
		if ($stdlog)
			fputs( $stdlog, "---Start---\n" );
		else
			$parm_debug_on = 0;
	}
	
	
	// ASTERISK * envía un montón de variables; esto las acepta y las guarda en un arreglo
	// http://www.voip-info.org/tiki-index.php?page=Asterisk%20AGI%20php
	while ( !feof($stdin) ) 
	{
		$temp = fgets( $stdin );
		if ( $temp === FALSE )
			break;
		
		if ($parm_debug_on)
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
	
	
	// Hay dos maneras de contactar un teléfono: por su canal o por su 
	// número de extensión local.  Esta siguiente sección extraerá ambos lados
	
	// dividir el Canal  SIP/11-Company-3ef4  o Zap/4-1 en sus componentes
	$channel = isset($agivar['agi_channel']) ? $agivar['agi_channel'] : '';
	$sta = '';
	$chan = '';
	if (!isset($agivar['agi_context'])) $agivar['agi_context'] = 'from-internal';
	
	if ( $parm_debug_on )
		fputs( $stdlog, "Channel: $channel\n" );
	
	if (preg_match('~^(.*)/(.*)-([0-9a-zA-Z].*)$~', $channel, $match) )
	{
		$sta = trim($match[2]);
		$chan = trim($match[1]);
		
		if ( $parm_debug_on )
			fputs( $stdlog, "Channel SPLIT-STA: $sta - CHAN: $chan\n" );
		
	}
	
	
	// Ir a dividir el Caller ID en sus componentes
	$callerid = isset($agivar['agi_callerid']) ? $agivar['agi_callerid'] : '';
	
	// Primero buscar la Extensión en <####> 
	if (preg_match('/<([ 0-9]+)>/', $callerid, $match) )
	{
		$cidn = trim($match[1]);
	}
	else	// No se encontró el <##...>: buscar el primer número de la cadena para usarlo como CID
	{
		if (preg_match('/([0-9]+)/', $callerid, $match) )
		{
			$cidn = trim($match[1]);
		}
		else
			$cidn = -1;		// indico un error: no se encontró número de caller id
	}
		
	
	//=========================================================================
	// Aquí interactuamos con quien llama.  Contestar el teléfono, etc.
	//=========================================================================
	
	
	$rc = execute_agi( "ANSWER ");
	
	sleep(1);	// Esperar a que se cree el canal y se envíen los paquetes RTP
				// En mi sistema, en la bienvenida solo se oía 'elcome'  Por eso hice una pausa de 1 segundo


	if ( !$rc['result'] )
		$rc = execute_agi( "STREAM FILE welcome \"\" ");


	// Comprobar si tenemos un archivo de Llamada de Despertador pendiente
	if ( $parm_chan_ext )
		$dir_check = "$chan.$sta.call";
	else
		$dir_check = "ext.$cidn.call";
	

	if ( $parm_operator_mode )
	{
		if ( $parm_chan_ext )
		{
			if ( $parm_debug_on )
				fputs( $stdlog, 'ERROR: Operator mode only works when $parm_chan_ext is set to 0. '.
							"This is because we don't know if the extension is SIP, ZAP, IAX....\n");

			$rc = execute_agi( "STREAM FILE something-terribly-wrong \"\" ");
			if ( !$rc['result'] )
				$rc = execute_agi( "STREAM FILE goodbye \"\" ");
			if ( !$rc['result'] )
				$rc = execute_agi( "HANGUP");
			exit;
		}
		else
		{

			$ext_ok = 0;
			foreach( $parm_operator_extensions AS $oe )
				if ( $oe == $cidn )
					$ext_ok = 1;
			
			$pound = 0;
			$loop = 0;

			if ( $ext_ok )
			{
				while ( !$rc['result'] && !$pound )
				{

					$rc = execute_agi( "STREAM FILE please-enter-the \"0123456789\" ");

					if ( !$rc['result'] )
						$rc = execute_agi( "STREAM FILE extension \"0123456789\" ");

					if ( !$rc['result'] )
						$rc = execute_agi( "STREAM FILE for \"0123456789\" ");

					if ( !$rc['result'] )
						$rc = execute_agi( "STREAM FILE your \"0123456789\" ");
					// Si llegamos aquí, todavía no han pulsado nada.
					if ( !$rc['result'] )
					{
						$rc = execute_agi( "GET DATA wakeup-call 15000 $parm_operator_ext_len");

						if ( isset($rc['timeout']) )
							$rc['result'] = '';
						else if ( $rc['result'] != -1 )
						{
							$pound = 1;
							$num = $rc['result'];
						}
						else if ( strlen( $rc['result'] ) != $parm_operator_ext_len )
							$rc['result'] = '';
					}

					if ( $rc['result'] != -1 )
					{


						if ($parm_debug_on)
							fputs( $stdlog, "We have digits: len=" . strlen( $rc['result']) . " val=$rc[result] \r\n\r\n" );


						// Esto comprueba cuántos dígitos hay; si son 2, pulsaron un dígito por adelantado, 
						if ( strlen( $rc['result'] ) == 2 && !$pound )
						{
							$num= $rc['result']-48;
							while ( strlen($num) < $parm_operator_ext_len && $rc['result'] > 0 && !$pound)
							{
								$rc = execute_agi( "WAIT FOR DIGIT 15000");
								if ($parm_debug_on)
									fputs( $stdlog, "We have a digit:" . strlen( $rc['result']) . "- $rc[result] \r\n" );


								if ( $rc['result'] >= 48 && $rc['result'] <= 57 )
									$num .= $rc['result'] - 48;
								else if ( $rc['result'] == '35' )		// El usuario pulsó la tecla #
									$pound = 1;
								else	
									$rc['result'] = 0;

							}
							//if (strlen($num) == 4 )
							$rc['result'] = $num;
						}

						if ($parm_debug_on)
							fputs( $stdlog, "Checking Results [$rc[result]] \r\n\r\n" );


						if ( strlen( $num ) <= 0 )
						{
							$pound = 0;
							$loop++;

							if ( $loop >= 3 )
							{
								$rc = execute_agi( "STREAM FILE goodbye \"\" ");
								if ( !$rc['result'] )
									$rc = execute_agi( "HANGUP");
								exit;

							}
						}
						else
						{
							$rc = execute_agi( "STREAM FILE you-entered \"\" ");

							if ( !$rc['result'] )
								$rc = execute_agi( "SAY DIGITS $num \"\" ");

							$cidn = $num;
							$dir_check = "ext.$num.call";
							$pound = 1;
						}

					}	
				}			
			}
		}
	}

	if ($parm_debug_on)
		fputs( $stdlog, "Checking Directory [$parm_call_dir] Check=[$dir_check]\n" );
	
	// Empecé a pensar que podríamos tener muchas llamadas de despertador pendientes, pero entonces
	// se volvió muy confuso cómo eliminar solo una de ellas.  No iba a
	// preguntar por todas y cada una.  Así que volví a UNA SOLA llamada de despertador
	// Pero esto obtendrá una lista de todas por si hay problemas
	$outc=0;
	$out = array();
	$dir_handle = @opendir( $parm_call_dir );
	while( $dir_handle && ($file = readdir($dir_handle )) !== FALSE )
	{
		if ($parm_debug_on)
			fputs( $stdlog, "File=$file\n" );
		
		// Comprobar si tenemos una llamada de despertador pendiente
		if (strstr( $file, $dir_check ) )
			$out[$outc++] = $file;
		
	}
	if ($dir_handle)
		closedir( $dir_handle );


	
	// Tienen una llamada de despertador pendiente
	if ( $outc )
	{
		$i = 0;
		while ( $i < $outc )
		{
			
			$wtime = strtok( $out[$i], '.' );
			
			if ($parm_debug_on)
				fputs( $stdlog, "wakeup found=$out[0] saying time $wtime\n" );
			
			
			say_wakeup( $wtime );
			$i++;
			
		}
		
	}
	
	
	// Comprobar si hay llamadas de despertador pendientes 
	if ( $outc )
	{
		// Empezar a preguntarles si quieren crear o eliminar una llamada de despertador
		while ( !$rc['result'] )
		{
			if ( !$rc['result'] )
				$rc = execute_agi( "STREAM FILE for-wakeup-call \"12\" ");
			if ( !$rc['result'] )
				$rc = execute_agi( "STREAM FILE press-1 \"12\" ");
			if ( !$rc['result'] )
				$rc = execute_agi( "STREAM FILE to-cancel-wakeup \"12\" ");
			if ( !$rc['result'] )
				$rc = execute_agi( "STREAM FILE press-2 \"12\" ");
			if ( !$rc['result'] )
			{
				$rc = execute_agi( "WAIT FOR DIGIT 15000");
			}
			if ( $rc['result'] != -1 )
			{
				if ( $rc['result'] == 49 || $rc['result'] == 50 )
				{
					; // Do nothing
				}
				else
				{
					// Esto era solo por diversión, si pulsan algo distinto de 1 o 2
					$rc['result'] = 0;
					$rc = execute_agi( "STREAM FILE you-dialed-wrong-number \"\" ");
					$rc = execute_agi( "STREAM FILE wrong-try-again-smarty \"\" ");
				}
				
			}
		}
	}
	else	// Por defecto, crear una llamada de despertador
		$rc['result'] = '49';
	// Procesar qué tecla pulsaron
	//  Compruebo la mayoría de mis Códigos de Retorno por si se cuelga la llamada
	//
	//  Siendo una persona de telefonía, quiero poder saltarme los avisos, así que permito introducir los datos sobre
	//  los avisos.  Hace más código, pero permite una entrada más rápida cuando ya se sabe qué teclear
	//
	switch( $rc['result'] )
	{
		case '49':	// Pulsó 1  - Esto es para programar una llamada de despertador NUEVA
		{
			$rc['result'] = 0;
			while ( !$rc['result'] )
			{
				$rc = execute_agi( "STREAM FILE please-enter-the \"0123456789\" ");
				
				if ( !$rc['result'] )
					$rc = execute_agi( "STREAM FILE time \"0123456789\" ");
				if ( !$rc['result'] )
					$rc = execute_agi( "STREAM FILE for \"0123456789\" ");
				if ( !$rc['result'] )
					$rc = execute_agi( "STREAM FILE your \"0123456789\" ");
				
				// Si llegamos aquí, todavía no han pulsado nada.
				if ( !$rc['result'] )
				{
					$rc = execute_agi( "GET DATA wakeup-call 15000 4");
					
					if ( isset($rc['timeout']) )
						$rc['result'] = '';
					else if ( $rc['result'] != -1  && $parm_short_entry )
						$rc['result'] = str_pad( $rc['result'], 4, '0', STR_PAD_LEFT );
					else if ( strlen( $rc['result'] ) != 4 )
						$rc['result'] = '';
				}
				
				if ( $rc['result'] != -1 )
				{
					
					
					if ($parm_debug_on)
						fputs( $stdlog, "We have digits: len=" . strlen( $rc['result']) . " val=$rc[result] \r\n\r\n" );
					
					
					// Esto comprueba cuántos dígitos hay; si son 2, pulsaron un dígito por adelantado, 
					// En caso contrario serán 4
					if ( strlen( $rc['result'] ) == 2 )
					{
						$num= $rc['result']-48;
						while ( strlen($num) < 4 && $rc['result'] > 0 )
						{
							$rc = execute_agi( "WAIT FOR DIGIT 15000");
							if ($parm_debug_on)
								fputs( $stdlog, "We have a digit:" . strlen( $rc['result']) . "- $rc[result] \r\n" );
							
							
							if ( $rc['result'] >= 48 && $rc['result'] <= 57 )
								$num .= $rc['result'] - 48;
							else if ( $rc['result'] == '35' && $parm_short_entry )		// El usuario pulsó la tecla #, quizá 700# para las 7:00
								$num = str_pad($num, 4, '0', STR_PAD_LEFT);
							else	
								$rc['result'] = 0;
							
						}
						if (strlen($num) == 4 )
							$rc['result'] = $num;
					}
					
					if ($parm_debug_on)
						fputs( $stdlog, "Checking Results [$rc[result]] \r\n\r\n" );
					
					// Introdujeron 4 dígitos: comprobar si es una hora válida o si colgaron
					
					$overTime =  ( $parm_prompt_ampm == 2 ) ? 1259 : 2359;
					
					if ( $rc['result'] > $overTime || strlen( $rc['result']) < 4 || substr($rc['result'],2,2) > 59 || $rc['result'] < 0)
					{
						$rc['result'] = 0;
						//$rc = execute_agi( "STREAM FILE invalid \"\" ");
						//$rc = execute_agi( "STREAM FILE time \"\" ");
						$rc = execute_agi( "STREAM FILE please-try-again \"\" ");
					}
					
					if (strlen( $rc['result'] ) == 4 && $rc['result'] == 0 )
						$rc['result'] = -2;	// Special 00:00 time
					
				}	
			}
			
			if ( $rc['result'] == -2 )
				$rc['result'] = '0000';	
			else if ( $rc['result'] == -1 )
				exit;			// El usuario colgó
			
			
			
			// Guardar la hora introducida
			$wtime = $rc['result'];
			
			
			// No sabemos quién es el usuario, así que si es menos de 1300 podría ser AM o PM; por tanto, preguntarles
			// si es am o pm
			if ( $wtime != -1 && $wtime < 1300 && $parm_prompt_ampm != 1)
			{
				$rc['result'] = 0;
				while ( !$rc['result'] )
				{
					
					if ( !$rc[result] )
						$rc = execute_agi( "GET DATA 1-for-am-2-for-pm 15000 1");
					
				}	
				
				switch( $rc['result'] )
				{
					case '1':			// Establecer AM: debe ser 1159 o menos
						if ( $wtime > 1159 )
							$wtime -= 1200;
						$rc['result'] = 0;
						break;
						
					case '2':			// Establecer PM: debe ser igual o superior a 1200
						if ( $wtime < 1159 )
							$wtime += 1200;
						$rc['result'] = 0;
						break;
				}
			}
			
			
			// En este punto tenemos una hora militar en la variable $wtime
			if ( $parm_chan_ext )
			{
				$wakefile = "$parm_temp_dir/$wtime.$chan.$sta.call";
				$callfile = "$parm_call_dir/$wtime.$chan.$sta.call";
			}
			else
			{
				$wakefile = "$parm_temp_dir/$wtime.ext.$cidn.call";
				$callfile = "$parm_call_dir/$wtime.ext.$cidn.call";
			}            
			
			if ($parm_debug_on)
				fputs( $stdlog, "Wakeup File [$wakefile]\n" );
			
			// Abrir un archivo de despertador para escribirlo.
			$wuc = fopen( $wakefile, 'w');
			
			if ( $wuc )
			{
				// Eliminar cualquier archivo antiguo de llamada de despertador que este sustituirá 
				for ($i=0; $i < $outc; $i++ )
				{
					if( file_exists( "$parm_call_dir/$out[$i]" ) )
					{
						if ($parm_debug_on)
							fputs( $stdlog, "Unlinking Old File [$parm_call_dir/$out[$i]]\n" );
						
						unlink( "$parm_call_dir/$out[$i]" );
					}
				}
				
				// He notado que el otro ejemplo de WAKEUP tiene un formato distinto.  Este me funcionó
				// Aquí es donde hacemos la llamada a la Extensión o al Canal.  La Extensión
				// es la mejor opción, pero requiere la información del caller ID.  El Canal
				// siempre debería llevarle de vuelta a donde se le llamó, siempre que esté en su sistema
				if ( $parm_chan_ext )
					fputs( $wuc, "channel: $chan/$sta\n" );
				else
					fputs( $wuc, "channel: Local/$cidn@$agivar[agi_context]\n" );
				
				fputs( $wuc, "maxretries: $parm_maxretries\n");
				fputs( $wuc, "retrytime: $parm_retrytime\n");
				fputs( $wuc, "waittime: $parm_waittime\n");
				fputs( $wuc, "callerid: $parm_wakeupcallerid\n");
				
				fputs( $wuc, "application: $parm_application\n");
				fputs( $wuc, "data: $parm_data\n");
				
				fclose( $wuc );
				
				$w = getdate();
				
				$w['hours']   = substr( $wtime, 0, 2 );
				$w['minutes'] = substr( $wtime, 2, 2 );
				
				$time_wakeup = mktime( substr( $wtime, 0, 2 ), substr( $wtime, 2, 2 ), 0, $w['mon'], $w['mday'], $w['year'] );
				
				$time_now = time( );
				
				if ($parm_debug_on)
					fputs( $stdlog, 'time_wakeup=' . date('l dS \of F Y h:i:s A', $time_wakeup) . " ($time_wakeup) | time_now=" . date('l dS \of F Y h:i:s A',$time_now) . " ($time_now)\n" );
				
				if ( $time_wakeup <= $time_now )
					$time_wakeup += 86400; // Añadir Un Día
				
				if ($parm_debug_on)
					fputs( $stdlog, 'Setting WAKEUP file to =' . date('l dS \of F Y h:i:s A', $time_wakeup) . " - $time_wakeup\n" );
				
				
				touch( $wakefile, $time_wakeup, $time_wakeup );
				
				rename( $wakefile, $callfile );
				
			}
			else
			{
				// No se pudo abrir el archivo.  Asegúrese de haber creado el directorio /var/lib/asterisk/wakeups
				if ($parm_debug_on)
					fputs( $stdlog, "Error opening file [$wakefile]\n" );
				
				$rc = execute_agi( "STREAM FILE something-terribly-wrong \"\" ");
				if ( !$rc['result'] )
					$rc = execute_agi( "STREAM FILE goodbye \"\" ");
				if ( !$rc['result'] )
					$rc = execute_agi( "HANGUP");
				exit;
			}
			
			//  Si tenemos un caller ID y se despierta por extensión, decir el número de extensión
			if ( $cidn && $parm_chan_ext == 0 )
			{
				$rc = execute_agi( "STREAM FILE for \"\" ");
				
				if ( !$rc['result'] )
					$rc = execute_agi( "STREAM FILE extension \"\" ");
				
				
				if ( !$rc['result'] )
					$rc = execute_agi( "SAY DIGITS $cidn \"\" ");
				
			}
			
			say_wakeup( $wtime );
			$rc['result'] = 0;
			
		}
			break;
			
			// Este es el FIN de una nueva llamada de despertador
			
			
		case '50':	// Pressed 2 - Delete old wakeup calls
		{
			// Recorrer la lista de archivos antiguos y desvincularlos/eliminarlos
			for ($i=0; $i < $outc; $i++ )
			{
				if( file_exists( "$parm_call_dir/$out[$i]" ) )
				{
					if ($parm_debug_on)
						fputs( $stdlog, "Unlinking Wakeup File [$parm_call_dir/$out[$i]]\n" );
					
					unlink( "$parm_call_dir/$out[$i]" );
				}
			}
			
			// Si hay Caller ID y se graba por Extensión, decir la extensión
			if ( $cidn && $parm_chan_ext == 0 )
			{
				$rc = execute_agi( "STREAM FILE for \"\" ");
				
				if ( !$rc['result'] )
					$rc = execute_agi( "STREAM FILE extension \"\" ");
				
				
				$L = strlen( $cidn );
				
				for( $i = 0; $i < $L && !$rc['result']; $i++ )
				{
					$cid_digits = substr( $cidn, $i, 1 );
					
					if ( !$rc['result'] )
						$rc = execute_agi( "SAY NUMBER $cid_digits \"\" ");
				}
			}
			
			$rc = execute_agi( "STREAM FILE wakeup-call-cancelled \"\" ");
			
			
		}
			break;
			
	}
	
	if ( !$rc['result'] )
		$rc = execute_agi( "STREAM FILE goodbye \"\" ");
	if ( !$rc['result'] )
		$rc = execute_agi( "HANGUP");
	if ($parm_debug_on)
		fclose($stdlog);
	exit;
}


// ----------------------------------------------
// Esto dirá la hora militar en formato AM/PM
// ----------------------------------------------
function say_wakeup( $wtime )
{
	GLOBAL	$stdin, $stdout, $stdlog, $parm_debug_on;
	
	$pm = 0;
	
	if ($wtime > 1159 )
	{
		$wtime -=1200;
		$pm = 1;
	}
	
	if ($wtime <= 59 )
		$wtime += 1200;
	
	if ( strlen( $wtime ) == 3 )
		$wtime = '0' . $wtime;
	
	
	$h = substr( $wtime, 0, 2 );
	$h1 = substr( $wtime, 0, 1 );
	$h2 = substr( $wtime, 1, 1 );
	$m = substr( $wtime, 2, 2 );
	$m1 = substr( $wtime, 2, 1);
	$m2 = substr( $wtime, 3, 1);
	
	
	if ($parm_debug_on)
		fputs( $stdlog, "Wakeup time is set to $wtime\n" );
	
	$rc = execute_agi( "STREAM FILE rqsted-wakeup-for \"\" ");
	
	if ( !$rc['result'] )
	{
		if ( $h1 == 0 ) 
			$rc = execute_agi( "SAY NUMBER $h2 \"\"");
		else
			$rc = execute_agi( "SAY NUMBER $h \"\"");
		
		if ( !$rc['result'] )
		{
			if ($m == 0 )
				$rc = execute_agi( "STREAM FILE digits/oclock \"\" ");
			else
			{		
				if ( $m1 == 0 ) 
				{
					$rc = execute_agi( "STREAM FILE digits/oh \"\" ");
					$rc = execute_agi( "SAY NUMBER $m2 \"\" ");
				}
				else
					$rc = execute_agi( "SAY NUMBER $m \"\"");
			}
			if ( !$rc['result'] )
			{
				if ( $pm )
					$rc = execute_agi( "STREAM FILE digits/p-m \"\" ");
				else
					$rc = execute_agi( "STREAM FILE digits/a-m \"\" ");
			}
		}
	}	
}


//--------------------------------------------------
// Esta función enviará el comando y obtendrá 
//	la respuesta de vuelta
//--------------------------------------------------
function execute_agi( $command )
{
	GLOBAL	$stdin, $stdout, $stdlog, $parm_debug_on;
	
	fputs( $stdout, $command . "\n" );
	fflush( $stdout );
	if ($parm_debug_on)
		fputs( $stdlog, $command . "\n" );
	
	$resp = fgets( $stdin, 4096 );
	
	if ($parm_debug_on)
		fputs( $stdlog, "      READ=$resp" );
	
	if ( preg_match("/^([0-9]{1,3}) (.*)/", $resp, $matches) ) 
	{
		if (preg_match('/result=([-0-9a-zA-Z]*)(.*)/', $matches[2], $match)) 
		{
			$arr['code'] = $matches[1];
			$arr['result'] = $match[1];
			if (isset($match[3]) && $match[3])
				$arr['data'] = $match[3];
			
			if ( trim( $match[2] ) == '(timeout)' ) 
			{
				//$arr['result'] = -1;
				$arr['timeout'] = TRUE;
			}
			
			if ($parm_debug_on)
				fputs( $stdlog, "1=$match[1], 2=$match[2]\n" );
			
			
			return $arr;
		} 
		else 
		{
			if ($parm_debug_on)
				fputs( $stdlog, "Couldn't figure out returned string, Returning code=$matches[1] result=0\n" );	
			$arr['code'] = $matches[1];
			$arr['result'] = 0;
			return $arr;
		}
	} 
	else 
	{
		if ($parm_debug_on)
			fputs( $stdlog, "Could not process string, Returning -1\n" );
		$arr['code'] = -1;
		$arr['result'] = -1;
		return $arr;
	}
} 
?>
