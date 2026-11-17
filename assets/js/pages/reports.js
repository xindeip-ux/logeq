function formatRealtimeDate(d) {
    var months = ["January","February","March","April","May","June","July","August","September","October","November","December"];
    var month = months[d.getMonth()];
    var day = d.getDate();
    var year = d.getFullYear();
    var hours = d.getHours();
    var minutes = d.getMinutes();
    var seconds = d.getSeconds();
    var ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12;
    hours = hours ? hours : 12;
    minutes = minutes < 10 ? '0' + minutes : minutes;
    seconds = seconds < 10 ? '0' + seconds : seconds;
    return month + ' ' + day + ', ' + year + ' ' + hours + ':' + minutes + ':' + seconds + ' ' + ampm;
}

function updatePrintTimestamps() {
    var now = new Date();
    var formatted = formatRealtimeDate(now);
    var els = document.querySelectorAll('.dynamic-print-time');
    for (var i = 0; i < els.length; i++) {
        els[i].textContent = formatted;
    }
}

function triggerPrint() {
    updatePrintTimestamps();
    window.print();
}

window.addEventListener('beforeprint', updatePrintTimestamps);
