;; Tlania festival server settings, loaded by festival.service after festival's own
;; initialisation (/usr/share/festival/init.scm, which also loads Debian's /etc/festival.scm):
;;   festival --server /etc/tlania/festival/tlania.scm
;; This file belongs to Tlania; the Festival page of Tlania (privileged helper "festival")
;; appends the tts_textasterisk definition below when it is missing.

;; Clients are matched by the host name their address resolves to: loopback only.
;; festival.service also allows only loopback addresses (IPAddressAllow=localhost).
(set! server_access_list '("localhost" "localhost\\.localdomain"))
;; Asterisk's Festival() application connects to port 1314 (festival.conf "port").
(set! server_port 1314)
;; Server log on standard output (the journal of festival.service).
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
