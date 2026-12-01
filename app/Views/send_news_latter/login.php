<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Newsletter login - Sia Immigration</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px;
               background: #f2f3f5; font-family: 'Segoe UI', Arial, sans-serif; color: #1f2430; }
        .box { width: 100%; max-width: 400px; background: #fff; border-radius: 16px; box-shadow: 0 8px 30px rgba(20,24,33,.08); overflow: hidden; }
        .bar { display: flex; height: 6px; } .bar i { flex: 1; }
        .in { padding: 30px 30px 26px; }
        .logo { display: block; width: 130px; height: auto; margin: 0 0 22px; }
        h1 { font-size: 21px; font-weight: 800; margin: 0 0 4px; }
        p.sub { margin: 0 0 22px; color: #6b7280; font-size: 13.5px; }
        label { display: block; font-size: 12.5px; font-weight: 700; color: #374151; margin: 0 0 6px; }
        input { width: 100%; height: 44px; border: 1px solid #e3e6ea; border-radius: 10px; padding: 0 13px; font-size: 14px; margin: 0 0 16px; color: #1f2430; }
        input:focus { outline: none; border-color: #c7cbd1; box-shadow: 0 0 0 3px rgba(241,91,98,.1); }
        button { width: 100%; height: 46px; border: 0; border-radius: 10px; background: #1f2430; color: #fff; font-size: 15px; font-weight: 700; cursor: pointer; }
        button:hover { background: #374151; }
        .err { background: #fdecec; color: #d63c45; border-radius: 10px; padding: 11px 14px; font-size: 13.5px; font-weight: 600; margin: 0 0 18px; }
        .foot { margin: 18px 0 0; font-size: 12.5px; color: #9aa0aa; text-align: center; }
    </style>
</head>
<body>
<div class="box">
    <div class="bar"><i style="background:#79B63C"></i><i style="background:#F5B51B"></i><i style="background:#F15B62"></i></div>
    <div class="in">
        <img class="logo" src="https://www.siaimmigration.com/assets/images/logo.png" alt="Sia Immigration">
        <h1>Send Newsletter</h1>
        <p class="sub">Sign in with your newsletter account.</p>
        <?php if (!empty($error)): ?><div class="err"><?php echo esc($error); ?></div><?php endif; ?>
        <form method="post" action="<?php echo base_url('newsletter/login'); ?>" autocomplete="on">
            <label for="em">Email</label>
            <input id="em" type="email" name="email" value="<?php echo esc($email ?? ''); ?>" required autofocus autocomplete="username">
            <label for="pw">Password</label>
            <input id="pw" type="password" name="password" required autocomplete="current-password">
            <button type="submit">Sign in</button>
        </form>
        <p class="foot">Sia Immigration team? Sign in on the CRM login page instead.</p>
    </div>
</div>
</body>
</html>
