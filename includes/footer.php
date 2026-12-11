  </main><!-- end main-content -->
</div><!-- end content-wrapper -->
</div><!-- end layout-wrapper -->

<!-- Chart.js FIRST (pages may use it before app.js) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<!-- Bootstrap -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- App -->
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
</body>
</html>
<?php if(function_exists('ob_get_level') && ob_get_level()) ob_end_flush(); ?>
