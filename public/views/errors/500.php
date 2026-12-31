<?php

declare(strict_types=1);

if (!defined('TRAILCART_ERROR_VIEW')) {
    http_response_code(403);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>500 Internal Server Error — TrailCart</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="min-h-screen bg-[#f5f3ee] text-[#1c1f1d] font-sans antialiased flex items-center justify-center p-6">
    <main class="max-w-md w-full bg-white border border-[#ddd7cb] rounded-2xl p-8 text-center shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#c47d3b]">Error 500</p>
        <h1 class="mt-2 text-2xl font-semibold text-[#1f3a2e]">Something went wrong</h1>
        <p class="mt-3 text-sm text-[#4a524d]">We hit an unexpected issue while processing your request. Please try again in a moment.</p>
        <a href="/" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Return Home</a>
    </main>
</body>
</html>
