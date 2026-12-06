$(document).ready(function () {

	$(":checkbox[name='chkoldstatus']").onOffSwitch({
        labelOn: $('#LBL_SWITCH_ON').val() || 'On',
        labelOff: $('#LBL_SWITCH_OFF').val() || 'Off',
        change: function ($input) {
        	var festival_activate = $input.is(":checked") ? "activate" : "deactivate";
        	$("#status").val(festival_activate);
            
            var arrAction            = new Array();
		    arrAction["action"]  = "change";
		    arrAction["menu"]	 = "festival";
		    arrAction["rawmode"] = "yes";
		    arrAction["status"]  = festival_activate;
		    request("index.php",arrAction,false,
			function(arrData,statusResponse,error)
			{
			    if (arrData["mb_title"] && arrData["mb_message"]) {
			    	$("#message_error").remove();
			    	if (document.getElementById("neo-contentbox-maincolumn")) {
			    		// la misma alerta que dibuja el tema (index.tpl), en verde si la acción tuvo éxito
			    		var isError = (arrData['mb_type'] === 'error');
			    		var $alert = $('<div class="div_msg_errors tl-alert" id="message_error" role="alert"></div>')
			    			.addClass(isError ? 'tl-alert--danger' : 'tl-alert--success');
			    		var $body = $('<div class="tl-alert__body"></div>')
			    			.append($('<div class="div_msg_errors_title tl-alert__title"></div>').text(arrData['mb_title']))
			    			.append($('<div class="div_msg_errors_content"></div>').text(arrData['mb_message']));
			    		var $close = $('<button type="button" class="div_msg_errors_dismiss tl-alert__close"><i class="fa fa-times" aria-hidden="true"></i></button>')
			    			.attr('aria-label', arrData['button_title'] || '')
			    			.on('click', function () { hide_message_error(); });
			    		$alert.append($('<i class="fa tl-alert__icon" aria-hidden="true"></i>')
			    				.addClass(isError ? 'fa-exclamation-circle' : 'fa-check-circle'))
			    			.append($body).append($close);
			    		$(".neo-module-content").first().prepend($alert);
			    	} else if (document.getElementById("elx-blackmin-content")) {
			    		var message = "<div class='ui-state-highlight ui-corner-all'>" +
							"<p>" +
							"<span style='float: left; margin-right: 0.3em;' class='ui-icon ui-icon-info'></span>" +
							"<span id='tlania-callcenter-info-message-text'>"+ arrData['mb_title'] + arrData['mb_message'] +"</span>" +
						    "</p>" +
						    "</div>";
			    		$("#elx-blackmin-content").prepend(message);
			    	} else {
			    		var message= "<div style='background-color: rgb(255, 238, 255);' id='message_error'><table width='100%'><tr><td align='left'><b style='color:red;'>" +
						  arrData['mb_title'] + "</b>" + arrData['mb_message'] + "</td> <td align='right'><input type='button' onclick='hide_message_error();' value='" +
						  arrData['button_title']+ "'/></td></tr></table></div>";
			    		$("body > table > tbody > tr > td").last().prepend(message);
			    	}
			    }
			});
        }
	});
});
