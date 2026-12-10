<?php $flash = \App\Core\Session::pullFlash(); if (!empty($_SESSION['_expired'])) { $flash[] = ['type' => 'warning', 'message' => 'Your session expired. Please sign in again.']; unset($_SESSION['_expired']); } ?>
<script type="application/json" class="flash-data"><?= json_encode($flash, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<div class="toast-container position-fixed top-0 end-0 p-3"></div>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="confirmModalTitle">Please confirm</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <p id="confirmModalBody" class="mb-2"></p>
        <div id="confirmReasonWrap" class="d-none">
          <label for="confirmReason" id="confirmReasonLabel" class="form-label small fw-semibold">Reason</label>
          <textarea id="confirmReason" class="form-control" rows="2" maxlength="255"></textarea>
          <div class="invalid-feedback">This field is required.</div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="button" id="confirmModalOk" class="btn btn-primary">Confirm</button></div>
    </div>
  </div>
</div>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('vendor/simple-datatables/simple-datatables.min.js') ?>"></script>
<?php if (!empty($charts)): ?><script src="<?= asset('vendor/chartjs/chart.umd.min.js') ?>"></script><?php endif; ?>
<?php if (!empty($calendar)): ?><script src="<?= asset('vendor/fullcalendar/index.global.min.js') ?>"></script><?php endif; ?>
<script src="<?= asset('js/app.js') ?>"></script>
<?php foreach ($scripts ?? [] as $s): ?><script src="<?= asset('js/' . $s) ?>"></script><?php endforeach; ?>
