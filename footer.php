<!-- Universal Footer Content -->
        <footer class="footer text-center py-3 mt-auto w-100 border-top shadow-sm" style="background-color: var(--bg-card); border-color: var(--border-light) !important; color: var(--text-muted) !important;">
            <div class="container-fluid">
                <small>&copy; <?= date('Y') ?> Student Attendance of BSIT 32006 IS. All rights reserved.</small>
            </div>
        </footer>

    </div> <!-- /#page-content-wrapper -->
</div> <!-- /#wrapper -->

<!-- Safe Sticky Footer CSS -->
<style>
    /* Makes sure page content expands to push footer down */
    #page-content-wrapper {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
    }
    #page-content-wrapper > .container-fluid,
    #page-content-wrapper > .container {
        flex: 1 0 auto;
    }
    footer.footer {
        flex-shrink: 0;
    }
</style>

<?php if(isset($_SESSION['admin_id'])): ?>
<!-- ADMIN PROFILE MODAL -->
<div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px; overflow: hidden;">
            <div class="modal-header border-0 pb-0" style="background: linear-gradient(135deg, #1e293b, #334155); height: 80px;">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" style="position: absolute; right: 20px; top: 20px;"></button>
            </div>
            
            <div class="modal-body text-center px-4 pb-4" style="margin-top: -50px;">
                <div class="bg-white rounded-circle d-inline-flex justify-content-center align-items-center shadow-sm mb-3" style="width: 100px; height: 100px; border: 4px solid var(--bg-card); background-color: var(--bg-card) !important;">
                    <i class="fas fa-user-tie fa-4x text-primary"></i>
                </div>
                
                <h3 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Administrator') ?></h3>
                <p class="text-muted mb-4">Officers</p>
                
                <div class="row text-start g-3">
                    <div class="col-12">
                        <div class="p-3 rounded border shadow-sm bg-light">
                            <small class="text-muted d-block fw-bold"><i class="fas fa-id-badge text-primary me-2"></i>Role</small>
                            <span class="fw-bold fs-5 text-dark">System Administrator</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 rounded border shadow-sm text-center bg-light">
                            <small class="text-muted d-block fw-bold mb-1">Status</small>
                            <span class="badge bg-success px-3 py-2 rounded-pill">Active <i class="fas fa-check-circle ms-1"></i></span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 rounded border shadow-sm text-center bg-light">
                            <small class="text-muted d-block fw-bold mb-1">Timezone</small>
                            <span class="fw-bold text-dark">Manila (PHT)</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Core Libraries -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- DataTables Core & Export Buttons -->
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>

<!-- Your Custom JS -->
<script src="assets/js/main.js"></script>

<!-- Layout, Theme, DataTables, and Security Scripts -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        
        // --- ADDED SECURITY & NATIVE FEEL LOGIC ---
        // 1. Disable Right-Click Context Menu
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
        });

        // 2. Block Keyboard Shortcuts (Ctrl+C, Ctrl+X, Ctrl+U, F12)
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && (e.key === 'c' || e.key === 'C' || e.key === 'x' || e.key === 'u' || e.key === 's')) {
                e.preventDefault();
                alert("Copying content or source code is restricted on this system.");
            }
            if (e.key === 'F12') {
                e.preventDefault();
            }
        });

        // 3. Intercept the Clipboard Copy Event
        document.addEventListener('copy', function(e) {
            e.preventDefault();
            alert("Copying from this system is not allowed!");
        });

        // 4. SENIOR DEV: Prevent Native Link & Image Dragging (App-like feel)
        document.addEventListener('dragstart', function(e) {
            if (e.target.tagName.toLowerCase() === 'a' || e.target.tagName.toLowerCase() === 'img') {
                e.preventDefault();
            }
        });
        // -----------------------------
        
        // 0. LOADER FADE OUT ON COMPLETE LOAD
        const loader = document.getElementById('loader-wrapper');
        if (loader) {
            loader.style.opacity = '0';
            setTimeout(() => {
                loader.style.display = 'none';
            }, 400);
        }

        // 1. SIDEBAR TOGGLE & MOBILE OVERLAY
        const menuToggle = document.getElementById('menu-toggle');
        const wrapper = document.getElementById('wrapper');
        
        if(menuToggle && wrapper) {
            const overlay = document.createElement('div');
            overlay.id = 'sidebar-overlay';
            wrapper.appendChild(overlay);
            
            menuToggle.addEventListener('click', function(e) {
                e.preventDefault();
                wrapper.classList.toggle('toggled');
            });

            overlay.addEventListener('click', function() {
                wrapper.classList.remove('toggled');
            });

            const sidebarLinks = document.querySelectorAll('.sidebar-link');
            sidebarLinks.forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth <= 768) {
                        wrapper.classList.remove('toggled');
                    }
                });
            });
        }

        // 2. DARK/LIGHT MODE TOGGLE
        const themeToggleBtn = document.getElementById('themeToggle');
        if(themeToggleBtn) {
            const themeIcon = themeToggleBtn.querySelector('i');
            
            if (document.documentElement.getAttribute('data-theme') === 'dark') {
                themeIcon.classList.replace('fa-moon', 'fa-sun');
            }

            themeToggleBtn.addEventListener('click', () => {
                const currentTheme = document.documentElement.getAttribute('data-theme');
                const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
                
                document.documentElement.setAttribute('data-theme', newTheme);
                localStorage.setItem('theme', newTheme);
                
                if (newTheme === 'dark') {
                    themeIcon.classList.replace('fa-moon', 'fa-sun');
                } else {
                    themeIcon.classList.replace('fa-sun', 'fa-moon');
                }
            });
        }
    });

    // 3. EXPORT BUTTONS GENERATOR
    $(document).ready(function() {
        if ($('#excelTable').length > 0) {
            if ($.fn.DataTable.isDataTable('#excelTable')) {
                $('#excelTable').DataTable().destroy();
            }
            
            $('#excelTable').DataTable({
                dom: '<"d-flex flex-column flex-md-row justify-content-between align-items-center mb-3"Bf>rt<"d-flex flex-column flex-md-row justify-content-between align-items-center mt-3"ip>',
                buttons: [
                    { extend: 'excelHtml5', className: 'btn btn-success btn-sm fw-bold px-3 shadow-sm' },
                    { extend: 'pdfHtml5', className: 'btn btn-danger btn-sm fw-bold px-3 shadow-sm' },
                    { extend: 'print', className: 'btn btn-primary btn-sm fw-bold px-3 shadow-sm' }
                ],
                pageLength: 25,
                responsive: true
            });
        }
    });
</script>

</body>
</html>