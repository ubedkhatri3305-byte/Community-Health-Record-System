<?php
http_response_code(404);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#3b99ae">
  <title>404 - Page Not Found | CHR</title>
  <link rel="icon" type="image/png" href="/assets/images/logo.png">
  <link rel="stylesheet" href="/assets/css/styles.css">
  <style>
    .err404-code {
      font-size: 3.4rem;
      font-weight: 900;
      line-height: 1;
      background: linear-gradient(135deg, #3b99ae, #0d9488);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      margin-bottom: 10px;
    }
  </style>
</head>
<body>
  <div class="center" style="min-height:100vh;padding:24px 14px;">
    <div class="card" style="max-width:440px;width:100%;text-align:center;padding:36px 26px;">
      <div class="err404-code">404</div>
      <h2 style="margin-bottom:8px;">Page Not Found</h2>
      <p style="color:var(--text-muted);font-size:14px;line-height:1.55;margin-bottom:24px;">
        The page you are looking for does not exist, was moved, or is unavailable.
      </p>
      <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
        <a class="btn" href="/index.php" style="width:auto;padding:11px 20px;">🏠 Back to Home</a>
        <button type="button" class="btn btn-secondary" onclick="window.history.back()" style="width:auto;padding:11px 20px;">⬅ Go Back</button>
      </div>
    </div>
  </div>
</body>
</html>
