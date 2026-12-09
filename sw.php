<?php
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
readfile(__DIR__ . '/offline-sw.js');