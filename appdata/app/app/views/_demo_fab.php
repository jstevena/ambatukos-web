<?php if (DemoService::bolehAkses()): ?>
<style>
  .demo-fab{position:fixed;left:16px;bottom:16px;z-index:60;display:inline-flex;align-items:center;gap:8px;padding:10px 16px;border-radius:999px;background:#e5484d;color:#fff;text-decoration:none;font-weight:700;font-size:13px;box-shadow:0 6px 18px rgba(229,72,77,.45)}
  .demo-fab:hover{filter:brightness(1.08);color:#fff}
  .demo-fab i{width:9px;height:9px;border-radius:50%;background:#fff;animation:demoPulse 1.4s infinite}
  @keyframes demoPulse{0%,100%{opacity:1}50%{opacity:.25}}
  @media (max-width:640px){.demo-fab{bottom:84px}}
  @media (prefers-reduced-motion:reduce){.demo-fab i{animation:none}}
</style>
<a class="demo-fab" href="/demo" title="Buka demo jatuh tempo"><i></i>Demo Mode</a>
<?php endif; ?>
