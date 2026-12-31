<?php

// /api/v1/* — har bir modul alohida faylda (Node'dagi src/routes/*.js ga mos)
foreach (glob(__DIR__ . '/hemu/*.php') as $f) require $f;
