<?php
require_once __DIR__ . '/functions.php';
start_session_once();

if (!is_logged_in()) {
    redirect_to('/digiskil/auth/login.php');
}

function require_role($required_role) {
    if (current_user_role() !== $required_role) {
        $role = current_user_role();
        switch ($role) {
            case 'learner':
                redirect_to('/digiskil/learner/dashboard.php');
            case 'facilitator':
                redirect_to('/digiskil/facilitator/dashboard.php');
            case 'admin':
                redirect_to('/digiskil/admin/dashboard.php');
            default:
                redirect_to('/digiskil/auth/login.php');
        }
        exit();
    }
}
?>