<?php use App\Core\Helpers; ?>

<?php
  $me = $auth->user();
  $canEditAny = $rbac->can('kb.entry.edit');
  $canEditOwn = $rbac->can('kb.entry.create') && (int)($e['created_by'] ?? 0) === (int)($me['id'] ?? 0) && (string)($e['status'] ?? '') === 'pending';
  $canDelete = $rbac->can('kb.entry.delete');
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div>
      <h1><?= Helpers::e($e['title']) ?></h1>
      <div class="small">Раздел: <?= Helpers::e($e['section_title'] ?? '-') ?> · Автор: <?= Helpers::e($e['author_nick'] ?? '-') ?></div>
      <div class="small" style="margin-top:6px">
        Статус: <b><?= Helpers::e((string)$e['status']) ?></b>
        <?php if (!empty($e['approved_at'])): ?> · Проверено: <?= Helpers::e((string)$e['approved_at']) ?><?php endif; ?>
      </div>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start">
      <a class="chip" href="<?= BASE_PATH ?>/kb?section=<?= (int)($e['section_id'] ?? 0) ?>&entry=<?= (int)$e['id'] ?>">Назад</a>
      <?php if ($canEditAny || $canEditOwn): ?>
        <a class="chip" href="<?= BASE_PATH ?>/kb/edit?id=<?= (int)$e['id'] ?>">Редактировать</a>
      <?php endif; ?>
      <?php if ($canDelete): ?>
        <form method="post" action="<?= BASE_PATH ?>/kb/delete" style="margin:0" onsubmit="return confirm('Удалить запись? Это действие нельзя отменить.');">
          <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
          <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
          <button class="btn-danger" type="submit">Удалить</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card" style="margin-top:16px">
  <?php if (trim($content) === ''): ?>
    <div class="small">Текст не найден (возможно, файл был удалён).</div>
  <?php else: ?>
    <style>.kb-render{line-height:1.5}.kb-render img{max-width:100%;height:auto;border-radius:10px}.kb-render pre{overflow:auto}.kb-render code{background:rgba(255,255,255,.06);padding:1px 4px;border-radius:6px}.kb-render pre code{background:transparent;padding:0}.kb-render p{margin:.5em 0}.kb-render ul,.kb-render ol{padding-left:1.2em}.kb-render blockquote{margin:.7em 0;padding:.4em .8em;border-left:3px solid rgba(255,255,255,.2);opacity:.95}</style>
    <div class="kb-render">
      <?= $contentHtml ?>
    </div>
  <?php endif; ?>
</div>
