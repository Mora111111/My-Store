<?php
$renderMessageHeading = static function (string $section, int $count): void { ?>
    <header class="message-section-header">
      <h2><?= lang($section . '_heading') ?> <bdi class="badge message-count"><?= Money::formatNumber($count) ?></bdi></h2>
      <p class="admin-helper-text"><?= lang($section . '_description') ?></p>
    </header>
<?php }; ?>
<section class="card message-section">
    <?php $renderMessageHeading('visitor_messages', count($contact_messages)); ?>
    <?php if ($contact_messages): ?>
    <div class="table-responsive" tabindex="0">
      <table>
        <thead>
          <tr>
            <th><?= lang('col_sender') ?></th>
            <th><?= lang('col_contact_info') ?></th>
            <th><?= lang('col_message') ?></th>
            <th><?= lang('col_date') ?></th>
            <th><?= lang('col_actions') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contact_messages as $row):
            $full_name = htmlspecialchars($row['first_name'] . ' ' . $row['last_name']);
          ?>
          <tr>
            <td><div style="font-weight:700; color:var(--admin-text-secondary);"><?= $full_name ?></div></td>
            <td>
              <div style="font-size:13px; color:var(--admin-text-muted); display: flex; flex-direction: column; gap: 5px;">
                  <a href="mailto:<?= htmlspecialchars($row['email']) ?>" style="color:var(--admin-primary-ink); text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                      <i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($row['email']) ?>
                  </a>
                  <?php if(!empty($row['phone'])): ?>
                  <a href="tel:<?= htmlspecialchars($row['phone']) ?>" style="color:var(--admin-success); text-decoration:none; display:inline-flex; align-items:center; gap:5px; direction:ltr; justify-content:flex-end;">
                      <i class="fa-solid fa-phone"></i> <?= htmlspecialchars($row['phone']) ?>
                  </a>
                  <?php else: ?>
                  <span><i class="fa-solid fa-phone" style="width:15px;"></i> ---</span>
                  <?php endif; ?>
              </div>
            </td>
            <td><div class="message-content" title="<?= htmlspecialchars($row['message']) ?>"><?= nl2br(htmlspecialchars($row['message'])) ?></div></td>
            <td><span class="date-badge"><?= date('Y-m-d', strtotime($row['created_at'])) ?></span></td>
            <td>
              <div class="actions-flex">
                <form method="POST" action="/admin/messages/delete" style="display:inline;" onsubmit="return confirm('<?= lang('confirm_delete_msg') ?>');">
                  <?= CSRF::getField() ?>
                  <input type="hidden" name="id" value="<?= $row['id'] ?>">
                  <input type="hidden" name="type" value="contact">
                  <button type="submit" class="btn-delete"><i class="fa-solid fa-trash"></i> <?= lang('btn_delete') ?></button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <?php $emptyMessage = 'no_visitor_messages'; require APP_DIR . '/Views/admin/empty_state.php'; ?>
    <?php endif; ?>
</section>

<section class="card message-section">
    <?php $renderMessageHeading('registered_messages', count($user_messages)); ?>
    <?php if ($user_messages): ?>
    <div class="table-responsive" tabindex="0">
      <table>
        <thead>
          <tr>
            <th><?= lang('col_customer') ?></th>
            <th><?= lang('col_subject') ?></th>
            <th><?= lang('col_message') ?></th>
            <th><?= lang('col_reply') ?></th>
            <th><?= lang('col_date') ?></th>
            <th><?= lang('col_actions') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($user_messages as $row):
            $reply_text = $row['reply'] ?? '';
            $status_badge = !empty($reply_text) ? '<span class="badge-success"><i class="fa-solid fa-check"></i> ' . lang('status_replied_badge') . '</span>' : '<span class="badge-warning"><i class="fa-solid fa-clock"></i> ' . lang('status_pending_badge') . '</span>';
          ?>
          <tr>
            <td><span class="user-badge"><i class="fa-solid fa-user"></i> ID: <?= $row['user_id'] ?></span></td>
            <td class="table-text" style="font-weight:600;"><?= htmlspecialchars($row['subject'] ?? lang('no_subject')) ?></td>
            <td><div class="message-content"><?= nl2br(htmlspecialchars($row['message'])) ?></div></td>
            <td><?= $status_badge ?></td>
            <td><span class="date-badge"><?= date('Y-m-d', strtotime($row['created_at'])) ?></span></td>
            <td>
              <div class="actions-flex">
                <button type="button" class="btn-reply" onclick="openReplyModal(<?= $row['id'] ?>, 'user', <?= htmlspecialchars(json_encode($reply_text)) ?>, <?= htmlspecialchars(json_encode($row['message'])) ?>)">
                  <i class="fa-solid fa-reply"></i> <?= !empty($reply_text) ? lang('btn_edit') : lang('btn_reply') ?>
                </button>
                <form method="POST" action="/admin/messages/delete" style="display:inline;" onsubmit="return confirm('<?= lang('confirm_delete_msg') ?>');">
                  <?= CSRF::getField() ?>
                  <input type="hidden" name="id" value="<?= $row['id'] ?>">
                  <input type="hidden" name="type" value="user">
                  <button type="submit" class="btn-delete"><i class="fa-solid fa-trash"></i></button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <?php $emptyMessage = 'no_registered_messages'; require APP_DIR . '/Views/admin/empty_state.php'; ?>
    <?php endif; ?>
</section>

<div id="replyModal" class="modal-overlay">
  <div class="modal-content-modern">
    <div class="modal-header-modern">
      <h3 class="modal-title-modern">
        <div class="icon-wrapper-modern"><i class="fa-solid fa-reply"></i></div>
        <?= lang('manage_reply_title') ?>
      </h3>
      <i class="fa-solid fa-xmark close-btn-modern" onclick="closeReplyModal()"></i>
    </div>
    <div class="modal-body-modern">
      <div class="admin-message-preview">
        <strong style="color:var(--admin-text-secondary); font-size:13px;"><i class="fa-solid fa-envelope-open-text"></i> <?= lang('incoming_message_text') ?></strong>
        <p id="display_full_message" style="margin:8px 0 0 0; color:var(--admin-text-muted); line-height:1.6; font-size:14px; max-height:150px; overflow-y:auto; padding-inline-start:5px; white-space:pre-wrap;"></p>
      </div>
      <form method="POST" action="/admin/messages/reply">
        <?= CSRF::getField() ?>
        <input type="hidden" name="type" id="modal_msg_type">
        <input type="hidden" name="msg_id" id="modal_msg_id">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <label style="font-weight:700; color:var(--admin-text-secondary);"><?= lang('write_reply_label') ?></label>
            <?php if (Setting::isFeatureEnabled('ai_tools')): ?>
            <button type="button" id="aiMessageBtn" class="btn-ai-reply" style="margin-bottom:0;">
              <i class="fa-solid fa-wand-magic-sparkles"></i> <?= lang('ai_suggest_reply_btn') ?>
            </button>
            <?php else: ?>
              <?php require APP_DIR . '/Views/admin/ai_lock.php'; ?>
            <?php endif; ?>
        </div>
        <textarea name="reply_text" id="modal_reply_text" class="textarea-modern" placeholder="<?= lang('reply_textarea_ph') ?>" required></textarea>
        <div class="modal-footer-modern">
          <button type="button" class="btn-cancel-modern" onclick="closeReplyModal()"><?= lang('cancel_btn') ?></button>
          <button type="submit" class="btn-save-modern"><i class="fa-solid fa-paper-plane"></i> <?= lang('send_save_reply_btn') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const modal = document.getElementById('replyModal');
const aiBtn = document.getElementById('aiMessageBtn');

function openReplyModal(id, type, currentReply, messageText) {
  document.getElementById('modal_msg_id').value = id;
  document.getElementById('modal_msg_type').value = type;
  document.getElementById('modal_reply_text').value = currentReply;
  document.getElementById('display_full_message').innerText = messageText;
  modal.style.display = 'flex';
}

function closeReplyModal() { modal.style.display = 'none'; }

window.onclick = (e) => { if (e.target == modal) closeReplyModal(); }

aiBtn?.addEventListener('click', async () => {
  const msgText = document.getElementById('display_full_message').innerText;
  const replyInput = document.getElementById('modal_reply_text');
  const csrfToken = document.querySelector('input[name="csrf_token"]').value;
  
  const originalHtml = aiBtn.innerHTML;
  aiBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <?= lang("ai_generating") ?>';
  aiBtn.disabled = true;
  
  try {
    const formData = new FormData();
    formData.append('prompt', msgText);
    formData.append('csrf_token', csrfToken);

    const res = await fetch('/ai/message-reply', { method: 'POST', body: formData });
    const data = await res.json();
    if (data.reply) replyInput.value = data.reply;
    else if (data.error) alert(data.error);
  } catch (e) {
    alert('<?= lang("ai_connection_error") ?>');
  } finally {
    aiBtn.innerHTML = originalHtml;
    aiBtn.disabled = false;
  }
});
</script>
