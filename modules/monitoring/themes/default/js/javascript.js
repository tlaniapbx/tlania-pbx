var modal;
var span;
var table;
var file;
var recordingAvailability = {};
var recordingChecksPending = {};

function showRecordingAvailability(id, available) {
    $('.recording-check').filter(function() {
        return $(this).attr('data-recording-id') == id;
    }).each(function() {
        $(this).find('.recording-pending').hide();
        $(this).find('.recording-actions').toggle(available);
        $(this).find('.recording-missing').toggle(!available);
    });
}

function checkVisibleRecordings(api) {
    var ids = [];
    $(api.rows({page: 'current'}).nodes()).find('.recording-check').each(function() {
        var id = $(this).attr('data-recording-id');
        if (Object.prototype.hasOwnProperty.call(recordingAvailability, id)) {
            showRecordingAvailability(id, recordingAvailability[id]);
        } else if (!recordingChecksPending[id]) {
            recordingChecksPending[id] = true;
            ids.push(id);
        }
    });

    if (ids.length == 0) return;
    $.ajax({
        url: './index.php',
        type: 'post',
        dataType: 'json',
        data: {
            menu: module,
            action: 'check_recordings',
            rawmode: 'yes',
            recording_ids: ids
        },
        success: function(response) {
            $.each(ids, function(index, id) {
                recordingAvailability[id] = response[id] === true;
                delete recordingChecksPending[id];
                showRecordingAvailability(id, recordingAvailability[id]);
            });
        },
        error: function() {
            $.each(ids, function(index, id) {
                delete recordingChecksPending[id];
            });
        }
    });
}

function playaudio(URL) {
    var xmlHttp = new XMLHttpRequest();
    xmlHttp.open( "GET", URL, false ); // false para una solicitud síncrona
    xmlHttp.send( null );
    temp_url=xmlHttp.responseText;
    var file = temp_url.replace(/&amp;/g, '&');
    var urlParams = new URLSearchParams(file);
    var namefile = urlParams.get('namefile')
        modal.style.display = "block";
    $('#myModal').css('top',$(window).scrollTop());
    Amplitude.init({
        "bindings": {
            37: 'prev',
        39: 'next',
        32: 'play_pause'
        },
        "songs": [
    {
        "name": namefile,
        "url": file,
    } 
    ],
        preload: "auto",
    });

    window.onkeydown = function(e) {
        return !(e.keyCode == 32);
    };

    Amplitude.play()
        boton=document.getElementById("play-pause");
    boton.className="amplitude-play-pause amplitude-playing";
}

// Exportación a CSV, hoja de cálculo y PDF (falla T5-04). La celda «Mensaje» trae el marcador
// «...», los enlaces Escuchar/Descargar y el aviso «No se encuentra la grabación», ocultos o no
// según la página: se exporta solo el nombre del archivo (atributo title del aviso) o vacío.
// Las demás celdas pasan por el mismo Buttons.stripData() que DataTables aplica por omisión.
// Texto de la confirmación de «Eliminar» con el número de grabaciones seleccionadas
function recordingDeleteConfirm(count) {
    return count == 1 ? deleteLabels.one : deleteLabels.many.replace('%d', count);
}

var recordingExportStrip = { stripHtml: true, stripNewlines: true, decodeEntities: true, trim: true };
function recordingExportBody(data, row, column, node) {
    var Buttons = $.fn.dataTable.Buttons;
    if (typeof data === 'string' && data.indexOf('recording-check') !== -1) {
        var m = /class="recording-missing" title="([^"]*)"/.exec(data);
        return m ? Buttons.stripData(m[1], recordingExportStrip) : '';
    }
    return Buttons.stripData(data, recordingExportStrip);
}
var recordingExportOptions = { columns: ':visible', format: { body: recordingExportBody } };

$(document).ready( function () {
    //audioplayer
    // Obtiene el modal
    modal = document.getElementById("myModal");

    // Obtiene el elemento <span> que cierra el modal
    span = document.getElementsByClassName("close")[0];
    // Cuando el usuario hace clic en <span> (x), se cierra el modal
    span.onclick = function() {
        modal.style.display = "none";
        Amplitude.stop()
    }
    // Cuando el usuario hace clic fuera del modal, se cierra
    window.onclick = function(event) {
        if (event.target == modal) {
            modal.style.display = "none";
            Amplitude.stop()
        }
    }


    //fin audioplayer

    if($("#filter_field").val() == "recordingfile"){
        document.getElementsByName("filter_value")[0].style.display="none";
        document.getElementById("filter_value_recordingfile").style.display="";
    }
    $("#filter_field").on('change', function(){
        if($(this).val() == "recordingfile"){
            document.getElementsByName("filter_value")[0].style.display="none";
            document.getElementById("filter_value_recordingfile").style.display="";
        }
        else{
            document.getElementsByName("filter_value")[0].style.display="";
            document.getElementById("filter_value_recordingfile").style.display="none";
        }
    });
    // select.rows: textos de la extensión Select («1 fila seleccionada»), que el archivo JSON no trae
    table = $('#CDRreport').DataTable( {
        "language": {
            "url": "/modules/"+module+"/lang/datatables."+lang+".json",
            select: { rows: selectLabels }
        },
          pagingType: "full_numbers",
          mark: true,
          data: cdrs,
          orderClasses: false,
          searchDelay: 500,
          // columnDefs: [
          //    { type: 'time-elapsed-dhms', targets: 8 },
          //],
          "order": [[ 0, "desc" ]],
          responsive: true,
          colReorder: true,
          lengthChange: true,
          select: {
              style: "multi+shift",
          blurable: true
          },
          bSort: true,
          "initComplete": function(settings, json) {
              buildData();
              checkVisibleRecordings(this.api());
              $('div.dataTables_filter input').off('keyup.DT input.DT');

              var searchDelay = null;

              $('div.dataTables_filter input').on('keyup', function() {
                  var search = $('div.dataTables_filter input').val();
                  clearTimeout(searchDelay);
                  searchDelay = setTimeout(function() {
                      if (search != null) {
                          table.search(search).draw();
                          buildData();
                      }
                  }, 1000);
              });
          },
          "drawCallback": function(settings) {
              checkVisibleRecordings(this.api());
          },
          "lengthMenu": [[10, 25, 50, 100], [10, 25, 50, 100]],
          "dom": '<"clear"><"top"<"row"<"col-md-12 nopadding"B>><"row"<"col-md-6 nopadding"l><"col-md-6 nopadding"f>>>'+
              '<"col-md-12 nopadding"rt>'+
              '<"bottom"<"row"<"col-md-6 nopadding"i><"col-md-6 nopadding"p>>><"clear">',
          buttons: [
          {
              className: 'btn-danger',
              text: '<i class="fa fa-eraser"></i> '+uiLabels.del,
              name: 'btn_delete',
              action: function () {
                  var data = table.rows( { selected: true } ).data();
                  var uniqueids=[];
                  if (data.length < 1) {
                      alert(uiLabels.noSelection);
                      return true;
                  }
                  if (!confirm(recordingDeleteConfirm(data.length))) {
                      return true;
                  }
                  for (var i=0; i < data.length ;i++){
                      uniqueids.push(data[i][0]);
                  }
                  var uidslist = uniqueids.join(",");
                  var date_start = document.getElementsByName("date_start")[0].value;
                  var date_end = document.getElementsByName("date_end")[0].value;
                  result = true;

                  $.ajax({
                      url:'./index.php',
                      type: 'post',
                      data: {submit_eliminar: 'yes', date_start: date_start, date_end: date_end, uniqueid: uidslist},
                      success: function(response) {
                          console.log('ok');
                      }
                  });
                  if (result == true) {
                      var rows = table
                          .rows( '.selected' )
                          .remove()
                          .draw();
                      buildData();
                  }
              }
          },
          {
              className: 'btn',
              text: '&nbsp'+'<i class="glyphicon glyphicon-eye-open"></i>'+'&nbsp',
              extend: 'colvis'
          },
          {
              className: 'btn',
              text: '&nbsp'+'<i class="glyphicon glyphicon-check"></i>'+'&nbsp',
              action: function() {
                  table.rows().deselect();
                  table.rows({
                      page: 'current'
                  }).select();
              }
          },
          {
              className: 'btn',
              text: '&nbsp'+'<i class="glyphicon glyphicon-unchecked"></i>'+'&nbsp',
              extend: 'selectNone'
          },
          {
              className: 'btn btn-link',
              extend: 'csvHtml5',
              exportOptions: recordingExportOptions,
          },
          {
              className: 'btn btn-link',
              extend: 'excelHtml5',
              exportOptions: recordingExportOptions,
          },
          {
              className: 'btn btn-link',
              extend: 'pdfHtml5',
              exportOptions: recordingExportOptions,
              orientation: 'landscape',
          },
          ],
    } );
    table.on( 'select', function ( e, dt, type, ix ) {
        var selected = dt.rows({selected: true});
        for (var i = 0; i < ix.length; i++) {
            dt.column( 6 , { 'search': 'applied' })
        .data()
        .filter( function ( value, index ) {
            if (value == chartLabels.deleted) {
                dt.rows(index).deselect();
            }
        });
        };    
        if ( selected.count() > 100 ) {
            dt.rows(ix).deselect();
        }
    });
});

document.onreadystatechange = function() { 
    if (document.readyState !== "complete") { 
        document.querySelector("#loader").style.visibility = "visible"; 
    } else { 
        document.querySelector("#loader").style.display = "none";
        if (puedeBorrar == 'false') {
            table.button( 'btn_delete:name' ).disable()
        }
    } 
}; 

// Colores del tema de Tlania (claro u oscuro) para la gráfica; si una propiedad
// no existe (otro tema), se usan los valores de Chart.js pensados para fondo blanco
function chartThemeColors() {
    var css = getComputedStyle(document.documentElement);
    function token(name, fallback) {
        var value = css.getPropertyValue(name).trim();
        return value !== '' ? value : fallback;
    }
    return {
        text: token('--tl-text', '#666666'),
        grid: token('--tl-border', 'rgba(0, 0, 0, 0.1)'),
        surface: token('--tl-surface', '#ffffff')
    };
}

// el conmutador claro/oscuro cambia data-tlania-theme sin recargar la página:
// la gráfica vuelve a leer los colores del tema y se redibuja
function applyChartTheme(chart) {
  var theme = chartThemeColors();
  ['x', 'y'].forEach(function(axis) {
    var scale = chart.options.scales[axis];
    scale.ticks.color = theme.text;
    scale.grid.color = theme.grid;
    scale.border.color = theme.grid;
  });
  chart.options.plugins.legend.labels.color = theme.text;
  chart.update('none');
}
if (window.MutationObserver) {
  new MutationObserver(function() {
    if (window.myChart1) { applyChartTheme(window.myChart1); }
  }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-tlania-theme'] });
}

function BuildChart(labels, datalabels, all, incoming, outgoing, queue, group, deleted) {
    var theme = chartThemeColors();
    if (
            window.myChart1 !== undefined
            &&
            window.myChart1 !== null
       ) {
           window.myChart1.destroy();
       }
    var ctx = document.getElementById("myChart").getContext('2d');
    window.myChart1 = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels, // Our labels
        datasets: [
    {
        label: datalabels[1], // Nombre de la serie
        data: incoming, // Our values
        borderColor: "#00cc44",
        backgroundColor: "#00cc44",
        fill: false,
        tension: 0.4,
        type: 'line'
    },
        {
            label: datalabels[2], // Nombre de la serie
        data: outgoing, // Our values
        borderColor: "#e68a00",
        backgroundColor: "#e68a00",
        fill: false,
        tension: 0.4,
        type: 'line'
        },
        {
            label: datalabels[3], // Nombre de la serie
            data: queue, // Our values
            borderColor: "#03d7fc",
            backgroundColor: "#03d7fc",
            fill: false,
            tension: 0.4,
            type: 'line'
        },
        {
            label: datalabels[4], // Nombre de la serie
            data: group, // Our values
            borderColor: "#e6e600",
            backgroundColor: "#e6e600",
            fill: false,
            tension: 0.4,
            type: 'line'
        },
        {
            label: chartLabels.deleted, // Nombre de la serie
            data: deleted, // Our values
            borderColor: "#e62e00",
            backgroundColor: "#e62e00",
            fill: false,
            tension: 0.4,
            type: 'line'
        },
        {
            label: datalabels[0], // Nombre de la serie
            data: all, // Nuestros valores
            backgroundColor: "#522b76",
            borderWidth: 1
        },
        ]
        },
        options: {
            responsive: true, // Indica a chart.js que responda adecuadamente.
            maintainAspectRatio: false, // Se agrega para evitar el comportamiento predeterminado de ancho/alto completo 
            scales: {
                x: {
                    ticks: { color: theme.text },
                    grid: { color: theme.grid },
                    border: { color: theme.grid }
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 2, color: theme.text
                    },
                    grid: { color: theme.grid },
                    border: { color: theme.grid }
                },
            },
            // opciones de los plugins incluidos (leyenda)
            plugins: {
                legend: {
                    labels: { color: theme.text }
                }
            }
        },
        // plugins propios de esta gráfica (no son las opciones de arriba): fondo del lienzo con la superficie del tema, que también queda en la imagen del PDF
        plugins: [{
            id: 'tlaniaThemeBackground',
            beforeDraw: function(chart) {
                var c = chart.ctx;
                c.save();
                c.globalCompositeOperation = 'destination-over';
                c.fillStyle = chartThemeColors().surface;
                c.fillRect(0, 0, chart.width, chart.height);
                c.restore();
            }
        }]
    });
    return myChart1;
}

function buildData() {
    var dates = [];
    var dates = table.column( 1 , { 'search': 'applied' })
        .data()
        .sort()
        .map( function ( val ) {
            return val.split(' ')[0];
        } )
    .unique();
    var x = document.getElementById('filter_value_recordingfile');
    var calltype = [];
    var descrip = [];
    // etiquetas traducidas por index.php (_tr): la serie total y la de eliminadas
    descrip.push(chartLabels.all);
    calltype.push("total");
    for (var i = 0; i < x.length; i++) {
        calltype.push(x[i].value);
        descrip.push(x[i].text);
    }
    date_total = [];
    for (var i = 0; i < dates.length; i++) {
        date_total[i] = 0;
    }
    for (var i = 0; i < calltype.length; i++) {
        name = calltype[i].replace(/\s/g, '');
        window[name+'_count'] = 0;
        window[name+'_total'] = [];
    }
    Deleted_count = 0;
    Deleted_total = [];
    for (var j = 0; j < dates.length; j++) {
        var cant1 =  table.column( 1 , { 'search': 'applied' })
            .data()
            .filter( function ( value, index ) {
                if (value == dates[j]) {
                    date_total[j]++;
                    data = table.cell( index, 6 ).data();
                    for (var i = 0; i < calltype.length; i++) {
                        if (data == descrip[i]) {
                            name = calltype[i].replace(/\s/g, '');
                            window[name+'_count']++;
                        }
                    }
                    if (data == chartLabels.deleted) {
                        Deleted_count++;
                    }
                    return true;
                } else {
                    return false;
                }
            } )
        .count();
        for (var i = 0; i < calltype.length; i++) {
            name = calltype[i].replace(/\s/g, '');
            window[name+'_total'].push(window[name+'_count']);
            window[name+'_count'] = 0;
        }
        Deleted_total.push(Deleted_count);
        Deleted_count = 0;
    }
    //Si es reportado solo un dia se agregar un registro antes y otro despues en 0 para mejor visualizacion
    if (dates.length == 1) {
        if (dates[0] == '') {
            date_total[0] = 0;
        }
        dates.unshift('');
        dates.push('');
        date_total.unshift('0');
        date_total.push('0');
        for (var i = 0; i < calltype.length; i++) {
            name = calltype[i].replace(/\s/g, '');
            window[name+'_total'].unshift('0');
            window[name+'_total'].push('0');
        }
        Deleted_total.unshift('0');
        Deleted_total.push('0');
    }
    var chart = BuildChart(dates, descrip, date_total, incoming_total, outgoing_total, queue_total, group_total, Deleted_total);
}


function downloadPDF2() {
    var newCanvas = document.querySelector('#myChart');
    var newCanvasImg = newCanvas.toDataURL("image/jpeg", 1.0);
    var jsPDF = window.jspdf.jsPDF;
    var doc = new jsPDF('landscape');
    doc.setFontSize(20);
    doc.text(15, 15, "Tlania CDR");
    doc.addImage(newCanvasImg, 'PNG', 10, 10, 280, 150 );
    var data = newCanvas.toDataURL();
    var docDefinition = {
        pageOrientation: 'landscape',
        pageSize: 'A4',
        content: [
            { text: 'Tlania CDR Chart', headlineLevel: 1 }, 
            " ",
            { text: document.getElementById("msgFilter").textContent, headlineLevel: 1 },
            " ", 
            {
                image: data,
                width: 750
            }
        ]
    };
    pdfMake.createPdf(docDefinition).download("cdr-chart.pdf");
 }
