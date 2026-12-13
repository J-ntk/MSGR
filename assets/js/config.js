/* MSGR site settings — edit here, no other file needs changing.
   leadEndpoint: where the contact form and quiz send enquiries.
     "/api/lead.php"  → the included PHP script: saves the lead (admin panel) and emails it (+ Telegram if set up).
   If sending fails the visitor is offered WhatsApp — the site never opens the visitor's mail app (a lost lead).
   The web app will later replace this with its own API URL. */
window.MSGR_CONFIG = {
  leadEndpoint: "/api/lead.php",
  whatsapp: "https://wa.me/306942770701",
  // Cloudflare Turnstile site key (public). Empty = no bot check widget. On deploy, GitHub Actions
  // fills it from the TURNSTILE_SITE_KEY variable; the secret key goes to the TURNSTILE_SECRET secret.
  turnstileSiteKey: ""
};
