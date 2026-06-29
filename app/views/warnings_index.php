<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Выговоры</h1>
  <p class="small">Тут — общий лог выговоров (последние 200). Управление выговорами делается из профиля сотрудника.</p>
  <hr>
  <table>
    <thead><tr><th>Когда</th><th>Кому</th><th>Кто</th><th>Действие</th><th>Причина</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="small"><?= Helpers::e($r['created_at']) ?></td>
          <td><a href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($r['target_nick']) ?>"><?= Helpers::e($r['target_nick']) ?></a></td>
          <td class="small"><?= Helpers::e($r['actor_nick']) ?></td>
          <td><?= $r['action']==='add'?'Выдан':'Снят' ?></td>
          <td><?= Helpers::e($r['reason']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="small">Пусто</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
