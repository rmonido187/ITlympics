<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('Admin');

header('Location: ../admin/accounts.php');
exit;
