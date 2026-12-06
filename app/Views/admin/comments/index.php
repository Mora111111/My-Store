<div class="card">
    <h2 style="margin-top:0;"><i class="fa-solid fa-comments"></i> <?= lang('admin_comments_title') ?></h2>
    <div class="table-responsive" tabindex="0">
      <table>
        <thead>
          <tr>
            <th><?= lang('col_product') ?></th>
            <th><?= lang('col_customer') ?></th>
            <th><?= lang('col_comment_rating') ?></th>
            <th><?= lang('col_status') ?></th>
            <th><?= lang('col_date') ?></th>
            <th><?= lang('col_actions') ?></th>
          </tr>
        </thead>
        <tbody>
        <?php if (!empty($comments)): ?>
          <?php foreach ($comments as $row):
            $raw_name = trim((string)($row['customer_name'] ?? ''));
            $raw_email = trim((string)($row['customer_email'] ?? ''));
            $name_matches_email = ($raw_email !== '' && strtolower($raw_name) === strtolower($raw_email));
            if ($raw_name === '' || $name_matches_email) {
              $display_name = $raw_email !== '' ? explode('@', $raw_email)[0] : $raw_name;
            } else {
              $display_name = $raw_name;
            }
            $safe_name = htmlspecialchars($display_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safe_email = htmlspecialchars($raw_email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safe_comment = htmlspecialchars($row['comment_text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safe_reply = htmlspecialchars($row['admin_reply'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $status_badge = !empty($row['admin_reply']) ? "<span class='badge-success'><i class='fa-solid fa-circle-check'></i> " . lang('status_replied') . "</span>" : "<span class='badge-warning'><i class='fa-solid fa-clock'></i> " . lang('status_pending') . "</span>";
          
            $u_rating = isset($row['user_rating']) ? (int)$row['user_rating'] : 5;
          ?>
          <tr>
            <td>
              <div style="display:flex; align-items:center; gap:12px;">
                <img src="<?= htmlspecialchars(Product::getImageUrl($row['image_url']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" width="50" height="50" style="border-radius:10px; object-fit:cover; border:1px solid var(--admin-border); background:var(--admin-surface);">
                <span style="font-weight:700; color:var(--admin-text-secondary); font-size:14px;"><?php echo htmlspecialchars($row['product_title']); ?></span>
              </div>
            </td>
            <td>
                <div style="display: flex; flex-direction: column; gap: 4px;">
                    <span class="user-badge" style="width: fit-content;"><i class="fa-solid fa-user"></i> <?php echo $safe_name; ?></span>
                    <?php if ($raw_email !== ''): ?>
                        <span style="font-size: 12px; color: var(--admin-text-muted); margin-right: 5px;"><i class="fa-solid fa-envelope"></i> <?php echo $safe_email; ?></span>
                    <?php else: ?>
                        <span style="font-size: 12px; color: var(--admin-border-strong); margin-right: 5px;"><?= lang('guest_no_email') ?></span>
                    <?php endif; ?>
                </div>
            </td>
            <td>
              <div style="margin-bottom:6px; color:var(--admin-warning); font-size:12px;">
                  <?php for($i=1; $i<=5; $i++) echo $i <= $u_rating ? '<i class="fa-solid fa-star"></i>' : '<i class="fa-regular fa-star"></i>'; ?>
              </div>
              <div class="comment-text" title="<?php echo $safe_comment; ?>"><?php echo $safe_comment; ?></div>
            </td>
            <td><?php echo $status_badge; ?></td>
            <td><span class="date-badge"><?php echo date('Y-m-d', strtotime($row['created_at'])); ?></span></td>
            <td>
              <div class="actions-flex">
                <button type="button" class="btn-reply" data-comment-id="<?= (int)$row['id'] ?>"
                  data-customer="<?= $safe_name ?>" data-comment="<?= $safe_comment ?>" data-reply="<?= $safe_reply ?>">
                  <i class="fa-solid fa-reply"></i> <?php echo !empty($safe_reply) ? lang('btn_edit') : lang('btn_reply'); ?>
                </button>
                <form method="POST" action="/admin/comments/delete" style="display:inline;" onsubmit="return confirm('<?= lang('confirm_delete_comment') ?>');">
                  <?= CSRF::getField() ?>
                  <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                  <button type="submit" class="btn-delete"><i class="fa-solid fa-trash"></i></button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="6" style="text-align:center; padding:50px; color:var(--admin-text-muted);"><?= lang('no_comments_found') ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
</div>

<div id="replyModal" class="modal-overlay">
  <div class="modal-content-modern">
    <div class="modal-header-modern">
      <h3 class="modal-title-modern">
        <div class="icon-wrapper-modern"><i class="fa-solid fa-comment-dots"></i></div>
        <?= lang('reply_to_customer') ?>
      </h3>
      <i class="fa-solid fa-xmark close-btn-modern" onclick="closeReplyModal()"></i>
    </div>
    <div class="modal-body-modern">
      <div class="admin-message-preview">
        <strong style="color:var(--admin-text-secondary); font-size:13px;"><?= lang('customer_comment_label') ?> (<span id="display_customer"></span>):</strong>
        <p id="display_comment" style="margin:8px 0 0 0; color:var(--admin-text-muted); line-height:1.6; font-size:14px; max-height:130px; overflow-y:auto; padding-inline-start:5px; white-space:pre-wrap;"></p>
        <input type="hidden" id="hidden_comment_text">
      </div>
      <form action="/admin/comments/reply" method="POST">
        <?= CSRF::getField() ?>
        <input type="hidden" name="comment_id" id="modal_comment_id">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
          <label style="font-weight:700; color:var(--admin-text-secondary);"><?= lang('official_admin_reply') ?></label>
          <?php if (Setting::isFeatureEnabled('ai_tools')): ?>
          <button type="button" id="aiSuggestBtn" class="btn-ai-reply" style="margin-bottom:0;">
            <i class="fa-solid fa-wand-magic-sparkles"></i> <?= lang('ai_suggest_reply') ?>
          </button>
          <?php else: ?>
            <?php require APP_DIR . '/Views/admin/ai_lock.php'; ?>
          <?php endif; ?>
        </div>
        <textarea name="admin_reply" id="modal_admin_reply" class="textarea-modern" placeholder="<?= lang('write_reply_placeholder') ?>" required></textarea>
        <div class="modal-footer-modern">
          <button type="button" class="btn-cancel-modern" onclick="closeReplyModal()"><?= lang('cancel_btn') ?></button>
          <button type="submit" class="btn-save-modern"><i class="fa-solid fa-paper-plane"></i> <?= lang('btn_save_publish') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const modal = document.getElementById('replyModal');
const aiBtn = document.getElementById('aiSuggestBtn');
const replyInput = document.getElementById('modal_admin_reply');

function openReplyModal(id, customerName, commentText, currentReply) {
  document.getElementById('modal_comment_id').value = id;
  document.getElementById('display_customer').textContent = customerName;
  document.getElementById('display_comment').textContent = commentText;
  document.getElementById('hidden_comment_text').value = commentText;
  replyInput.value = currentReply;
  modal.style.display = 'flex';
}

document.querySelectorAll('.btn-reply[data-comment-id]').forEach(button => {
  button.addEventListener('click', () => {
    const { commentId, customer, comment, reply } = button.dataset;
    openReplyModal(commentId, customer, comment, reply);
  });
});

function closeReplyModal() { modal.style.display = 'none'; }

window.onclick = (e) => { if (e.target == modal) closeReplyModal(); }

aiBtn?.addEventListener('click', async () => {
  const commentText = document.getElementById('hidden_comment_text').value;
  const csrfToken = document.querySelector('input[name="csrf_token"]').value;
  
  const originalHtml = aiBtn.innerHTML;
  aiBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <?= lang('ai_thinking') ?>';
  aiBtn.disabled = true;
  
  try {
    const formData = new FormData();
    formData.append('comment', commentText);
    formData.append('csrf_token', csrfToken);

    const res = await fetch('/ai/comment', { method: 'POST', body: formData });
    const data = await res.json();
    
    if (data.reply) replyInput.value = data.reply;
    else if (data.error) alert(data.error);
  } catch (e) {
    alert('<?= lang('ai_connection_error') ?>');
  } finally {
    aiBtn.innerHTML = originalHtml;
    aiBtn.disabled = false;
  }
});
</script>
