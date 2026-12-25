<?php
// Vercel function entrypoint: serves the application shell for "/" and "/index.php".
// vercel.json rewrites "/" and "/index.php" to this function.
require dirname(__DIR__) . '/app/render_app.php';
