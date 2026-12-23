<?php
/**
 * File: includes/footer.php
 * Purpose: Bottom of every page (closes the layout and loads script.js).
 */
if (!defined('APP_RUNNING')) {
    exit('Direct access not allowed.');
}
$ftr_user = current_user();
?>
<?php if ($ftr_user): ?>
        </main>
    </div>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<script src="<?php echo e(url('assets/script.js')); ?>"></script>
</body>
</html>
