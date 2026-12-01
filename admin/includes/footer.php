  </main><!-- end .admin-content -->
</div><!-- end .admin-main -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<?php
// Determine depth for asset path
$depth = substr_count($_SERVER['SCRIPT_NAME'], '/', strpos($_SERVER['SCRIPT_NAME'], 'admin') + 1) - 1;
$assetPath = str_repeat('../', $depth) . 'assets/js/admin.js';
?>
<script src="/admin/assets/js/admin.js"></script>
</body>
</html>
