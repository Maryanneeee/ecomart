<?php
// includes/footer.php
?>
<?php if (empty($skipMainClose)): ?></main><?php endif; ?>

<footer class="site-footer">
  <div class="container">
    <div class="footer__grid">

      <div class="footer__col">
        <div class="footer__logo">🌿 <?= APP_NAME ?></div>
        <p>Africa's AI-powered sustainable marketplace. Shop smarter, live greener.</p>
        <div class="footer__social" style="display: flex; gap: 15px; align-items: center;">
          <a href="https://x.com/ecomart" target="_blank" rel="noopener" aria-label="X">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
              <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 24.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
            </svg>
          </a>

          <a href="https://instagram.com/ecomart" target="_blank" rel="noopener" aria-label="Instagram">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
              <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z" />
            </svg>
          </a>

          <a href="https://wa.me/254792773229" target="_blank" rel="noopener" aria-label="WhatsApp">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
              <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 00-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
            </svg>
          </a>
        </div>
      </div>

      <div class="footer__col">
        <h4>Shop</h4>
        <ul>
          <li><a href="<?= url('pages/search.php') ?>">All Products</a></li>
          <li><a href="<?= url('pages/eco-filter.php') ?>">🌿 Eco Products</a></li>
          <li><a href="<?= url('pages/group-buys.php') ?>">👥 Group Deals</a></li>
          <li><a href="<?= url('pages/new-arrivals.php') ?>">✨ New Arrivals</a></li>
        </ul>
      </div>

      <div class="footer__col">
        <h4>My Account</h4>
        <ul>
          <li><a href="<?= url('pages/account.php') ?>">Profile</a></li>
          <li><a href="<?= url('pages/orders.php') ?>">Orders</a></li>
          <li><a href="<?= url('pages/wishlist.php') ?>">Wishlist</a></li>
          <li><a href="<?= url('pages/register.php') ?>">Become a Seller 🏪</a></li>
        </ul>
      </div>

      <div class="footer__col">
        <h4>Payment Methods</h4>
        <div class="payment-icons">
          <a href="<?= url('pages/payment-settings.php') ?>" class="payment-badge">📱 M-Pesa</a>
          <a href="<?= url('pages/payment-settings.php') ?>" class="payment-badge">💳 Visa</a>
          <a href="<?= url('pages/payment-settings.php') ?>" class="payment-badge">📲 Airtel Money</a>
          <a href="<?= url('pages/payment-settings.php') ?>" class="payment-badge">💵 Cash on Delivery</a>
        </div>
        <h4 style="margin-top:1rem">🌐 Language</h4>
        <div>
          <?php foreach (SUPPORTED_LANGS as $code => $label): ?>
            <a href="<?= url('api/set-lang.php?lang=' . $code) ?>"
              class="lang-tag lang-option <?= ($code === ($_SESSION['lang'] ?? 'en')) ? 'lang-tag--active' : '' ?>"
              data-lang="<?= e($code) ?>"
              title="Switch to <?= e($label) ?>">
              <?= e($label) ?>
            </a>
          <?php endforeach; ?>
          <?php if (isLoggedIn()): ?>
            <div style="margin-top:.5rem;">
              <a href="<?= url('pages/account.php') ?>#preferences"
                style="font-size:.75rem; color:var(--text-muted);">⚙️ Language preferences →</a>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <div class="footer__bottom">
      <p>© <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.</p>
      <div class="footer__links">
        <a href="<?= url('pages/support.php') ?>">Support</a>
      </div>
    </div>
  </div>
</footer>

<style>
  /* Base styling to make language links look like visible buttons */
  .lang-tag {
    display: inline-block;
    padding: 0.35rem 0.85rem;
    margin: 0.2rem 0.2rem 0.2rem 0;
    border: 1px solid var(--border, #ccc);
    border-radius: 20px;
    /* Gives it a modern 'pill' shape */
    font-size: 0.85rem;
    text-decoration: none;
    color: inherit;
    transition: all 0.2s ease;
    background: rgba(128, 128, 128, 0.05);
  }

  .lang-tag:hover {
    border-color: var(--primary);
    color: var(--primary);
    background: rgba(0, 166, 81, 0.05);
    /* Subtle green tint on hover */
  }

  /* Your existing active styling */
  .lang-tag--active {
    background: var(--primary) !important;
    color: #fff !important;
    border-color: var(--primary) !important;
  }

  .payment-badge {
    display: inline-block;
    text-decoration: none;
    color: inherit;
    transition: transform .15s, box-shadow .15s;
  }

  .payment-badge:hover {
    transform: translateY(-2px);
    box-shadow: 0 3px 8px rgba(0, 0, 0, .15);
    color: var(--primary);
  }
</style>

<style>
  .lang-tag--active {
    background: var(--primary) !important;
    color: #fff !important;
    border-color: var(--primary) !important;
  }

  .payment-badge {
    display: inline-block;
    text-decoration: none;
    color: inherit;
    transition: transform .15s, box-shadow .15s;
  }

  .payment-badge:hover {
    transform: translateY(-2px);
    box-shadow: 0 3px 8px rgba(0, 0, 0, .15);
    color: var(--primary);
  }
</style>
<script src="<?= url('assets/js/main.js') ?>"></script>

<?php if (!empty($extraScripts)) echo $extraScripts; ?>

<div id="ai-chat-widget" style="position: fixed; bottom: 20px; right: 20px; z-index: 9999; font-family: sans-serif;">

  <button onclick="document.getElementById('chat-window').style.display = 'flex';" style="background-color: #1E3A5F; color: white; border: 2px solid #2E8B57; border-radius: 50%; width: 60px; height: 60px; font-size: 24px; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.3); transition: transform 0.2s;">
    ✨
  </button>

  <div id="chat-window" style="display: none; width: 350px; height: 500px; background: white; border-radius: 12px; box-shadow: 0 8px 24px rgba(0,0,0,0.2); position: absolute; bottom: 75px; right: 0; flex-direction: column; overflow: hidden; border: 1px solid #e2e8f0;">

    <div style="background-color: #1A2B4C; color: white; padding: 16px; font-weight: bold; display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #2E8B57;">
      <span style="display: flex; align-items: center; gap: 8px;">✨ EcoMart AI</span>
      <span onclick="document.getElementById('chat-window').style.display = 'none';" style="cursor: pointer; font-size: 18px; opacity: 0.8;">✖</span>
    </div>

    <div id="chat-messages" style="flex: 1; padding: 15px; overflow-y: auto; background-color: #f8fafc; display: flex; flex-direction: column; gap: 12px;">
      <div style="background: #e2e8f0; color: #1e293b; padding: 12px 16px; border-radius: 15px 15px 15px 4px; align-self: flex-start; max-width: 85%; font-size: 0.95rem;">
        Jambo! How are you feeling today? I can help you find exactly what you need based on your mood or the occasion.
      </div>
    </div>

    <div style="padding: 12px; background: white; border-top: 1px solid #e2e8f0; display: flex; gap: 8px;">
      <input type="text" id="chat-input" placeholder="Type a mood, occasion, or item..." style="flex: 1; padding: 12px 16px; border: 1px solid #cbd5e1; border-radius: 24px; outline: none; font-size: 0.95rem; background: #f1f5f9;">
      <button id="chat-send-btn" style="background-color: #2E8B57; color: white; border: none; border-radius: 50%; width: 44px; height: 44px; cursor: pointer; display: flex; align-items: center; justify-content: center;">
        ➤
      </button>
    </div>
  </div>
</div>

<script>
  // Chat processing logic with Session Memory
  document.addEventListener('DOMContentLoaded', function() {
    const chatInput = document.getElementById('chat-input');
    const sendBtn = document.getElementById('chat-send-btn');
    const messagesArea = document.getElementById('chat-messages');
    const chatWindow = document.getElementById('chat-window');

    if (!chatInput || !sendBtn) return;

    // ── NEW: Load history from Session Storage ──
    let chatHistory = JSON.parse(sessionStorage.getItem('ecomart_chat_history')) || [];

    // If we have history, clear the default "Jambo" message and load past messages
    if (chatHistory.length > 0) {
      messagesArea.innerHTML = '';
      chatHistory.forEach(msg => drawMessage(msg.text, msg.sender));
    }

    // Make trigger function available globally
    window.triggerAIChat = function(prefilledMessage) {
      chatWindow.style.display = 'flex';
      chatInput.value = prefilledMessage;
      sendMessage();
    };

    async function sendMessage() {
      const text = chatInput.value.trim();
      if (!text) return;

      // Add user message to UI and save to history
      appendAndSave(text, 'user');
      chatInput.value = '';

      // Add temporary thinking bubble (we do NOT save this to history)
      const thinkingId = drawMessage('...', 'bot');

      try {
        const formData = new URLSearchParams();
        formData.append('message', text);

        const response = await fetch('<?= APP_URL ?? "" ?>/api/chat-assistant.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
          },
          body: formData.toString()
        });

        const data = await response.json();

        // Remove thinking bubble
        const thinkingEl = document.getElementById(thinkingId);
        if (thinkingEl) thinkingEl.remove();

        if (data.success) {
          // Add AI response to UI and save to history
          appendAndSave(data.reply, 'bot');
        } else {
          drawMessage('Sorry, my system is currently offline.', 'bot');
        }
      } catch (error) {
        const thinkingEl = document.getElementById(thinkingId);
        if (thinkingEl) thinkingEl.remove();
        drawMessage('Connection error. Please check your network.', 'bot');
      }
    }

    sendBtn.addEventListener('click', sendMessage);
    chatInput.addEventListener('keypress', (e) => {
      if (e.key === 'Enter') sendMessage();
    });

    // Helper: Draws message on screen AND saves it to browser memory
    function appendAndSave(text, sender) {
      drawMessage(text, sender);
      chatHistory.push({
        text: text,
        sender: sender
      });
      sessionStorage.setItem('ecomart_chat_history', JSON.stringify(chatHistory));
    }

    // Helper: Just draws the message on screen
    function drawMessage(text, sender) {
      const msgDiv = document.createElement('div');
      const isUser = sender === 'user';
      const uniqueId = 'msg-' + Date.now() + Math.random();
      msgDiv.id = uniqueId;

      msgDiv.style.padding = '12px 16px';
      msgDiv.style.borderRadius = isUser ? '15px 15px 4px 15px' : '15px 15px 15px 4px';
      msgDiv.style.maxWidth = '85%';
      msgDiv.style.fontSize = '0.95rem';
      msgDiv.style.lineHeight = '1.4';
      msgDiv.style.alignSelf = isUser ? 'flex-end' : 'flex-start';
      msgDiv.style.backgroundColor = isUser ? '#2E8B57' : '#e2e8f0';
      msgDiv.style.color = isUser ? 'white' : '#1e293b';
      msgDiv.innerHTML = text.replace(/\n/g, '<br>');

      messagesArea.appendChild(msgDiv);
      messagesArea.scrollTop = messagesArea.scrollHeight;
      return uniqueId;
    }
  });
</script>