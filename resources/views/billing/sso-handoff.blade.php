<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin">
    <title>Opening secure billing | Arcane Sites</title>
</head>
<body>
    <main>
        <h1>Opening secure billing</h1>
        <p>If you are not redirected automatically, select Continue.</p>
        <form id="billing-handoff" method="post" action="{{ $action }}">
            <input type="hidden" name="code" value="{{ $code }}">
            <button type="submit">Continue to billing</button>
        </form>
    </main>
    <script nonce="{{ $nonce }}">document.getElementById('billing-handoff').submit();</script>
</body>
</html>
