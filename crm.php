<?php
/*
Plugin Name: Sistema CRM Jurídico
Description: Gestão integrada com módulos separados.
Version: 1.0
Author: Seu Nome
*/

if (!defined('ABSPATH')) exit;

// 1. Criação do Menu Principal e Submenus
add_action('admin_menu', 'crm_configurar_menus');

function crm_configurar_menus() {
    // Menu Pai
    add_menu_page('CRM Dashboard', 'Meu CRM', 'manage_options', 'crm-dashboard', 'crm_carregar_dashboard', 'dashicons-balance-scale', 6);
    
    // Submenus (Atalhos na lateral)
    add_submenu_page('crm-dashboard', 'Clientes', 'Clientes', 'manage_options', 'crm-clientes', 'crm_carregar_clientes');
    add_submenu_page('crm-dashboard', 'Intimações', 'Intimações PJe', 'manage_options', 'crm-intimacoes', 'crm_carregar_intimacoes');
}

// 2. Funções que "chamam" os arquivos separados
function crm_carregar_dashboard() {
    include plugin_dir_path(__FILE__) . 'dashboard.php';
}

function crm_carregar_clientes() {
    include plugin_dir_path(__FILE__) . 'clientes.php';
}

function crm_carregar_intimacoes() {
    include plugin_dir_path(__FILE__) . 'intimacoes.php';
}