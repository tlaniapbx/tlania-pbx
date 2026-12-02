;; Ajustes del servidor festival de Tlania, cargados por festival.service después de la
;; inicialización propia de festival (/usr/share/festival/init.scm, que también carga el /etc/festival.scm de Debian):
;;   festival --server /etc/tlania/festival/tlania.scm
;; Este archivo pertenece a Tlania; la página de Festival de Tlania (helper privilegiado "festival")
;; agrega la definición de tts_textasterisk de abajo cuando falta.

;; Los clientes se identifican por el nombre de host al que resuelve su dirección: solo loopback.
;; festival.service también permite únicamente direcciones de loopback (IPAddressAllow=localhost).
(set! server_access_list '("localhost" "localhost\\.localdomain"))
;; La aplicación Festival() de Asterisk se conecta al puerto 1314 ("port" de festival.conf).
(set! server_port 1314)
;; Registro del servidor en la salida estándar (el journal de festival.service).
(set! server_log_file t)

(define (tts_textasterisk string mode)
"(tts_textasterisk STRING MODE)
Apply tts to STRING. This function is specifically designed for
use in server mode so a single function call may synthesize the
string.
This function name may be added to the server safe functions."
   (let ((wholeutt (utt.synth (eval (list 'Utterance 'Text string)))))
      (utt.wave.resample wholeutt 8000)
      (utt.wave.rescale wholeutt 5)
      (utt.send.wave.client wholeutt)))
