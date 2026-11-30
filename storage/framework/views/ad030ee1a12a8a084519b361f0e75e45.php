<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $__env->yieldContent('code'); ?> - <?php echo $__env->yieldContent('title'); ?> | Helpdesk Lite</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
        .card { max-width: 420px; width: 100%; background: #fff; border: 1px solid #e2e8f0; border-radius: 24px; padding: 32px; text-align: center; box-shadow: 0 4px 20px rgba(15,23,42,.04); }
        .code { display: inline-block; padding: 6px 14px; border-radius: 999px; background: #f0fdfa; color: #0d9488; font-weight: 800; font-size: 13px; margin-bottom: 12px; }
        h1 { font-size: 20px; font-weight: 800; margin: 0 0 8px; }
        p { font-size: 13px; color: #64748b; line-height: 1.6; margin: 0 0 22px; }
        a { display: inline-block; padding: 10px 20px; background: #0d9488; color: #fff; text-decoration: none; font-size: 13px; font-weight: 700; border-radius: 12px; }
        a:hover { background: #0f766e; }
    </style>
</head>
<body>
    <div class="card">
        <div class="code"><?php echo $__env->yieldContent('code'); ?></div>
        <h1><?php echo $__env->yieldContent('title'); ?></h1>
        <p><?php echo $__env->yieldContent('message'); ?></p>
        <a href="/">Kembali ke Beranda</a>
    </div>
</body>
</html>
<?php /**PATH C:\laragon\www\helpdesk-lite\resources\views\errors\layout.blade.php ENDPATH**/ ?>