<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
  /* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2021 Issabel Foundation                                |
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
  $Id: paloSantoFestival.class.php, Thu 20 May 2021 08:48:27 AM EDT, nicolas@issabel.com
*/

class paloSantoFestival{
    /**
     * Mensaje de descripción del error
     *
     * @var string
     */
    var $errMsg;

    /**
     * Constructor. Establece el atributo errMsg como una cadena vacía
     *
     */
    /**
     * Binario de Festival que se busca: el que ejecuta festival.service y el que revisa el helper privilegiado
     * (/usr/bin/festival del paquete festival de Debian), de modo que la página, el helper y
     * la unidad coincidan en "instalado".
     *
     * @var array
     */
    private $_festivalBinaries;

    /**
     * systemctl que se usa para preguntar si festival.service (la unidad que maneja el helper) está activa
     *
     * @var string
     */
    private $_systemctl;

    function __construct(?array $festivalBinaries = NULL, $systemctl = '/usr/bin/systemctl')
    {
        $this->errMsg = "";
        $this->_festivalBinaries = is_null($festivalBinaries)
            ? array('/usr/bin/festival')
            : $festivalBinaries;
        $this->_systemctl = $systemctl;
    }

    /**
     * Función que verifica si el binario de festival está instalado
     *
     * @return  boolean   true si existe un binario de festival ejecutable
     */
    function isFestivalInstalled()
    {
        foreach ($this->_festivalBinaries as $bin) {
            if (is_file($bin) && is_executable($bin)) return TRUE;
        }
        return FALSE;
    }

    /**
     * Función que activa el servicio festival
     *
     * @return  int   0 si festival se activó, 1 si festival.scm se modificó
     *                antes de la activación, -1 si hubo error.
     */
    function activateFestival()
    {
        if (!$this->isFestivalInstalled()) {
            $this->errMsg = _tr("Festival is not installed");
            return -1;
        }
        $output = $retval = NULL;
        exec('/usr/bin/tlania-helper festival --enable 2>&1', $output, $retval);
        if ($retval != 0) {
            $this->errMsg = implode(' ', $output);
            return -1;
        }
        if (count($output) > 0 && strpos($output[0], 'Modified') !== FALSE) return 1;
        return 0;        
    }

    /**
     * Función que desactiva el servicio festival
     *
     * @return  boolean   true si el servicio festival se desactivó correctamente, false si no
     */
    function deactivateFestival()
    {
        if (!$this->isFestivalInstalled()) {
            $this->errMsg = _tr("Festival is not installed");
            return FALSE;
        }
        $output = $retval = NULL;
        exec('/usr/bin/tlania-helper festival --disable', $output, $retval);
        return ($retval == 0);        
    }

    /**
     * Función que verifica si el servicio festival se está ejecutando
     *
     * @return  boolean   true si el servicio festival se está ejecutando, false si no
     */
    function isFestivalActivated()
    {
        if (!$this->isFestivalInstalled()) return FALSE;

        // El servidor es la unidad que el helper habilita e inicia: se pregunta a systemd (argv, sin shell)
        // en lugar de buscar cualquier proceso llamado festival.
        $null = array('file', '/dev/null', 'r+');
        $pipes = NULL;
        $proc = @proc_open(array($this->_systemctl, 'is-active', '--quiet', 'festival.service'),
            array(0 => $null, 1 => $null, 2 => $null), $pipes);
        if (!is_resource($proc)) return FALSE;
        return (proc_close($proc) == 0);
    }

    /**
     * Función que devuelve la variable del atributo de error de esta clase
     *
     * @return  string   cadena con el mensaje de error
     */
    function getError()
    {
        return $this->errMsg;
    }
}
?>
