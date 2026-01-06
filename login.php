<?php
/**
 * Interface Externa do CRM - Login
 */

// 1. Carrega o núcleo do WordPress para usar $wpdb e sessões
$path = $_SERVER['DOCUMENT_ROOT']; 
require_once($path . '/wp-load.php');

// 2. Verifica se o usuário já está logado (opcional)
if (is_user_logged_in() && !isset($_GET['force_login'])) {
    // Redireciona para o Dashboard do seu CRM se já estiver logado
    // wp_redirect(home_url('/dashboard-crm')); 
    // exit;
}

// ... Restante do seu código de processamento de POST ...
// DICA: Substitua sua conexão $conn pelo global $wpdb do WordPress
global $wpdb;