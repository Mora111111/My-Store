<?php
$storefrontWhatsApp = ($storefrontMarketing['whatsapp_enabled'] ?? 0) === 1 ? ($storefrontMarketing['whatsapp_number'] ?? null) : null;
?>
<?php if ($storefrontAi || $storefrontWhatsApp !== null): ?>
  <div class="store-support">
    <?php if ($storefrontWhatsApp !== null): ?>
      <?php $message = $storefrontMarketing['whatsapp_message_' . Setting::locale()] ?? ''; ?>
      <a class="store-support-button store-whatsapp" href="<?= htmlspecialchars('https://wa.me/' . $storefrontWhatsApp . '?text=' . rawurlencode($message)) ?>"
        target="_blank" rel="noopener noreferrer" aria-label="<?= htmlspecialchars(lang('store_whatsapp')) ?>">
        <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
      </a>
    <?php endif; ?>
    <?php if ($storefrontAi): ?>
      <details class="store-chatbot" id="storefront-chatbot">
        <summary class="store-support-button" aria-label="<?= htmlspecialchars(lang('store_chat_title')) ?>">
          <i class="fa-regular fa-comment-dots" aria-hidden="true"></i>
        </summary>
        <form class="store-chat-form" method="post" action="/ai/chatbot" data-unavailable="<?= htmlspecialchars(lang('ai_chat_unavailable')) ?>">
          <?= CSRF::getField() ?>
          <label for="store-chat-message"><?= htmlspecialchars(lang('store_chat_title')) ?></label>
          <input id="store-chat-message" name="prompt" maxlength="4000" dir="auto" required placeholder="<?= htmlspecialchars(lang('store_chat_prompt')) ?>">
          <button type="submit"><?= htmlspecialchars(lang('store_chat_send')) ?></button>
          <p role="status" dir="auto"></p>
        </form>
      </details>
    <?php endif; ?>
  </div>
<?php endif; ?>
