<?php
// Copie para config.php fora da pasta pública e configure as variáveis abaixo.
return [
  'DB_HOST' => 'localhost',
  'DB_NAME' => 'ninfavtt',
  'DB_USER' => 'ninfavtt_user',
  'DB_PASS' => 'ALTERE_AQUI',
  'BASE_URL' => 'https://pantanalweb.com.br/ninfavtt',
  'GEMINI_API_KEY' => '',
  'GEMINI_IMAGE_MODEL' => 'gemini-2.5-flash-image',
  'GEMINI_TEXT_MODEL' => 'gemini-flash-latest',
  // Opcional: senha de instalação separada (>=16 caracteres). Se vazia, use DB_PASS no instalador.
  'INSTALL_TOKEN' => '',
  'APP_KEY' => 'SUBSTITUA_POR_STRING_ALEATORIA_DE_PELO_MENOS_32_CARACTERES',
];
