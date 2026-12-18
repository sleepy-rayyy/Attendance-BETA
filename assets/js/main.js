$(document).ready(function() {
    
    // Bring loader back ONLY when a form is submitted
    $('form').on('submit', function() {
        if (!$(this).parents('.dataTables_filter').length) {
            // Remove the CSS animation so it stays on screen during processing
            $('#loader-wrapper').css({
                'animation': 'none',
                'opacity': '1',
                'visibility': 'visible'
            });
        }
    });

    // Event delegation for Edit buttons
    $(document).on('click', '.edit-btn', function() {
        $('#modal_student_id').val($(this).data('id'));
        $('#modal_student_name').val($(this).data('name'));
    });

    // Initialize Students Table
    if ($('#studentsTable').length) {
        $('#studentsTable').DataTable({ "responsive": true, "language": { "search": "Search:" } });
    }
    
    // Initialize Sessions Table
    if ($('#sessionsTable').length) {
        $('#sessionsTable').DataTable({ "order": [[0, "desc"]] }); 
    }

    // Master Excel Table with Export Buttons
    if ($('#excelTable').length) {
        if ($.fn.DataTable.isDataTable('#excelTable')) {
            $('#excelTable').DataTable().destroy();
        }

        var reportTitle = 'Attendance Report (' + $('#excelTable').data('start') + ' to ' + $('#excelTable').data('end') + ')';

        $('#excelTable').DataTable({
            "pageLength": 25,
            "language": { "search": "Filter by student:" },
            "scrollX": true,
            "dom": "<'row mb-3'<'col-md-6'B><'col-md-6'f>>" +
                   "<'row'<'col-md-12'tr>>" +
                   "<'row'<'col-md-5'i><'col-md-7'p>>",
            buttons: [
                { extend: 'excelHtml5', className: 'btn btn-success me-2', text: '<i class="fas fa-file-excel"></i> Excel', exportOptions: { columns: ':not(:last-child)' } },
                { extend: 'pdfHtml5', className: 'btn btn-danger me-2', text: '<i class="fas fa-file-pdf"></i> PDF', orientation: 'landscape', pageSize: 'A4', exportOptions: { columns: ':not(:last-child)' } },
                { extend: 'print', className: 'btn btn-secondary', text: '<i class="fas fa-print"></i> Print Table', title: reportTitle, exportOptions: { columns: ':not(:last-child)' } }
            ]
        });
    }
    
    // Auto-hide alerts
    setTimeout(function() {
        $('.alert-success, .alert-danger, .alert-warning').fadeOut('slow');
    }, 4000);
});