<?php
session_start();

// sirf admin_update_id hatao
unset($_SESSION['admin_update_id']);

echo "cleared";