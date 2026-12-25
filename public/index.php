<?php
// Local development front controller (php -S ... -t public).
// The shared renderer also powers the Vercel function entrypoint api/app.php.
require dirname(__DIR__) . '/app/render_app.php';
