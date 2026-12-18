(() => {
  "use strict";

  const boot = () => {
    if (document.querySelector("#campus-chatbot")) return;

    const root = document.createElement("div");
    root.className = "campus-chatbot";
    root.id = "campus-chatbot";
    root.innerHTML = `
      <section class="campus-chatbot-panel" id="campus-chatbot-panel" aria-label="Campus Finds assistant" hidden>
        <header class="campus-chatbot-header">
          <div class="campus-chatbot-avatar" aria-hidden="true">✦</div>
          <div><strong>ONLINE LOST AND FOUND</strong><span>Campus assistant</span></div>
          <button class="campus-chatbot-close" id="campus-chatbot-close" type="button" aria-label="Close assistant">×</button>
        </header>
        <div class="campus-chatbot-messages" id="campus-chatbot-messages" aria-live="polite">
          <article class="campus-chat-message assistant">
            <strong>Hello!</strong><p>Paste a CF ticket number to check its status, or ask whether a specific item has been reported missing.</p>
          </article>
        </div>
        <div class="campus-chatbot-suggestions" id="campus-chatbot-suggestions">
          <button type="button" data-chatbot-prompt="Check my report status">Check status</button>
        </div>
        <form class="campus-chatbot-form" id="campus-chatbot-form">
          <label class="sr-only" for="campus-chatbot-input">Type your question</label>
          <textarea id="campus-chatbot-input" maxlength="1000" rows="1" placeholder="Type your question…"></textarea>
          <button type="submit" aria-label="Send message">➤</button>
        </form>
        <p class="campus-chatbot-note">Never share a password or private ownership proof.</p>
      </section>
      <button class="campus-chatbot-toggle" id="campus-chatbot-toggle" type="button" aria-expanded="false" aria-controls="campus-chatbot-panel">
        <span aria-hidden="true">✦</span><span>Chat with us</span>
      </button>
    `;
    document.body.append(root);

    const panel = root.querySelector("#campus-chatbot-panel");
    const toggle = root.querySelector("#campus-chatbot-toggle");
    const close = root.querySelector("#campus-chatbot-close");
    const messages = root.querySelector("#campus-chatbot-messages");
    const suggestions = root.querySelector("#campus-chatbot-suggestions");
    const form = root.querySelector("#campus-chatbot-form");
    const input = root.querySelector("#campus-chatbot-input");
    let csrfToken = "";
    let sending = false;

    const setOpen = (open) => {
      panel.hidden = !open;
      toggle.setAttribute("aria-expanded", String(open));
      if (open) window.setTimeout(() => input.focus(), 0);
    };

    const appendMessage = (text, type = "assistant") => {
      const article = document.createElement("article");
      article.className = `campus-chat-message ${type}`;
      const paragraph = document.createElement("p");
      paragraph.textContent = text;
      article.append(paragraph);
      messages.append(article);
      messages.scrollTop = messages.scrollHeight;
      return article;
    };

    const ensureCsrf = async () => {
      if (csrfToken) return csrfToken;
      const response = await fetch("api.php?action=current", { credentials: "same-origin" });
      const session = await response.json();
      csrfToken = String(session.csrfToken || "");
      return csrfToken;
    };

    const sendMessage = async (message) => {
      if (sending || !message) return;
      sending = true;
      appendMessage(message, "user");
      input.value = "";
      const typing = appendMessage("Typing…", "assistant typing");
      try {
        const token = await ensureCsrf();
        const response = await fetch("chatbot-api.php", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            ...(token ? { "X-CSRF-Token": token } : {})
          },
          body: JSON.stringify({ message })
        });
        const result = await response.json().catch(() => ({}));
        typing.remove();
        if (!response.ok) {
          appendMessage(result.error || "The assistant is unavailable right now.");
          return;
        }
        appendMessage(result.reply || "I do not have an answer for that yet.");
        if (result.answer_type === "yes_no") {
          suggestions.replaceChildren();
          if (result.follow_up) {
            appendMessage(result.follow_up);
            const openReport = document.createElement("button");
            openReport.type = "button";
            openReport.textContent = "Yes, open Report Items";
            openReport.addEventListener("click", () => {
              window.location.href = "report-item.php";
            });
            const decline = document.createElement("button");
            decline.type = "button";
            decline.textContent = "No, thanks";
            decline.addEventListener("click", () => {
              suggestions.replaceChildren();
              suggestions.hidden = true;
            });
            suggestions.append(openReport, decline);
            suggestions.hidden = false;
          } else {
            suggestions.hidden = true;
          }
        } else if (Array.isArray(result.suggestions) && result.suggestions.length) {
          suggestions.hidden = false;
          suggestions.replaceChildren();
          result.suggestions.slice(0, 4).forEach((prompt) => {
            const button = document.createElement("button");
            button.type = "button";
            button.dataset.chatbotPrompt = prompt;
            button.textContent = prompt;
            button.addEventListener("click", () => sendMessage(prompt));
            suggestions.append(button);
          });
        } else {
          suggestions.replaceChildren();
          suggestions.hidden = true;
        }
      } catch (error) {
        typing.remove();
        console.error("Campus Finds chatbot request failed.", error);
        appendMessage("The assistant could not connect. Try again after the PHP server is running.");
      } finally {
        sending = false;
        input.focus();
      }
    };

    toggle.addEventListener("click", () => setOpen(panel.hidden));
    close.addEventListener("click", () => setOpen(false));
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && !panel.hidden) setOpen(false);
    });
    suggestions.querySelectorAll("[data-chatbot-prompt]").forEach((button) => {
      button.addEventListener("click", () => sendMessage(button.dataset.chatbotPrompt || ""));
    });
    input.addEventListener("keydown", (event) => {
      if (event.key === "Enter" && !event.shiftKey) {
        event.preventDefault();
        form.requestSubmit();
      }
    });
    form.addEventListener("submit", (event) => {
      event.preventDefault();
      sendMessage(input.value.trim());
    });
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot, { once: true });
  } else {
    boot();
  }
})();
