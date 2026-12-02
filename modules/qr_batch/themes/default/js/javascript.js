$(document).ready(function(){
    var content = "<input type='text' class='bss-input' onKeyDown='event.stopPropagation();' onKeyPress='addSelectInpKeyPress(this,event)' onClick='event.stopPropagation()' placeholder='"+_tr('Add Hostname')+"'> <span class='glyphicon glyphicon-plus addnewicon' onClick='addSelectItem(this,event,1);'></span>";
    var divider = $('<option/>').addClass('divider').data('divider', true);
    var addoption = $('<option/>', {class: 'addItem'}).data('content', content);
    var hostoption = $('<option/>').data('content', window.location.host).val(window.location.host);
    $('.selectpicker').selectpicker();
    if($('.selectpickeradd option[value="'+window.location.host+'"]').length==0) {
        $('.selectpickeradd').append(hostoption);
    }
    // bootstrap-select >= 1.13 sanea data-content; la fila de agregar nombre de host es
    // marcado estático de este módulo (input + manejadores en línea), así que se conserva tal cual.
    $('.selectpickeradd').append(divider).append(addoption).selectpicker({ sanitize: false });
});

function addSelectItem(t,ev) {
   ev.stopPropagation();
   var bs = $(t).closest('.bootstrap-select')

   var txt=bs.find('.bss-input').val().replace(/[|]/g,"");
   var txt=$(t).prev().val().replace(/[|]/g,"");
   if (txt.trim()=='') return;
   
   var p = $('#asteriskip');
   var o=$('option', p).eq(-2);
   o.before( $("<option>", { "selected": true, "text": txt}) );
   p.selectpicker('refresh');

}

function addSelectInpKeyPress(t,ev) {
   ev.stopPropagation();

   // no se permite el carácter de barra vertical (|)
   if (ev.which==124) ev.preventDefault();

   // la tecla Enter agrega la opción
   if (ev.which==13)
   {
      ev.preventDefault();
      addSelectItem($(t).next(),ev);
   }
}

function _tr(texto) {
   if(typeof(lang[texto])=='undefined') {
       return texto;
   } else {
       return lang[texto];
   }
}
