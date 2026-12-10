<?php $this->layout('public', ['title' => 'Frequently Asked Questions']); ?>
<div class="container mt-4" style="max-width:860px">
  <h1 class="h2 serif mb-4">Frequently asked questions</h1>
  <div class="accordion" id="faq">
    <?php foreach ($faqs as $i => $f): ?>
      <div class="accordion-item">
        <h2 class="accordion-header"><button class="accordion-button<?= $i ? ' collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faq<?= (int) $f['id'] ?>"><?= e($f['question']) ?></button></h2>
        <div id="faq<?= (int) $f['id'] ?>" class="accordion-collapse collapse<?= $i ? '' : ' show' ?>" data-bs-parent="#faq"><div class="accordion-body"><?= nl2br(e($f['answer'])) ?></div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (!$faqs): ?><?= $this->partial('empty', ['icon' => 'question-circle', 'message' => 'No FAQs published yet.']) ?><?php endif; ?>
</div>
