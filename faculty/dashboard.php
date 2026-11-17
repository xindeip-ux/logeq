<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['faculty']);
require __DIR__ . '/../student/dashboard.php';
