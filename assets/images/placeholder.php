<?php
// This file generates a placeholder image on the fly
// It's used when products have no uploaded image
header('Content-Type: image/svg+xml');
echo '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400" viewBox="0 0 400 400">
  <rect width="400" height="400" fill="#F3F4F6"/>
  <text x="200" y="190" text-anchor="middle" font-family="Arial" font-size="60">🛍️</text>
  <text x="200" y="240" text-anchor="middle" font-family="Arial" font-size="16" fill="#9CA3AF">No Image</text>
</svg>';
