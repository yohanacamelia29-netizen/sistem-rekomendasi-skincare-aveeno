<?php
// Vercel function entrypoint: handles every JSON API call.
// vercel.json rewrites "/api.php" to this function, preserving ?action=... query params.
require dirname(__DIR__) . '/app/api_controller.php';
