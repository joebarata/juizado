<?php
/*
Plugin Name: Sistema CRM Jurídico
Description: Gestão integrada com módulos separados e suporte a Kanban/Agenda.
Version: 1.5
Author: Seu Nome
*/

if (!defined('ABSPATH')) exit;

// 1. Registro dos Menus e Submenus
add_action('admin_menu', 'crm_setup_menus_completo');

function crm_setup_menus_completo() {
    // Menu Principal (Dashboard)
    add_menu_page('CRM Dashboard', 'Meu CRM', 'manage_options', 'crm-dashboard', 'crm_render_dash_file', 'dashicons-balance-scale', 6);
    
    // Submenus - Slugs padronizados para coincidir com os links da Dashboard
    add_submenu_page('crm-dashboard', 'Clientes', 'Clientes', 'manage_options', 'crm-clientes', 'crm_render_clientes_file');
    add_submenu_page('crm-dashboard', 'Intimações', 'Intimações PJe', 'manage_options', 'crm-intimacoes', 'crm_render_intimacoes_file');
    add_submenu_page('crm-dashboard', 'Financeiro', 'Financeiro', 'manage_options', 'crm-financeiro', 'crm_render_financeiro_file');
    add_submenu_page('crm-dashboard', 'Processos', 'Processos', 'manage_options', 'crm-processos', 'crm_render_processos_file');
    add_submenu_page('crm-dashboard', 'Agenda', 'Agenda', 'manage_options', 'crm-agenda', 'crm_render_agenda_file');
    add_submenu_page('crm-dashboard', 'Equipe', 'Equipe', 'manage_options', 'crm-advogados', 'crm_render_advogados_file');
    add_submenu_page('crm-dashboard', 'Fluxo Leads', 'Fluxo Leads', 'manage_options', 'crm-kanban', 'crm_render_kanban_file');
    add_submenu_page('crm-dashboard', 'Modelos', 'Modelos', 'manage_options', 'crm-documentos', 'crm_render_documentos_file');
    add_submenu_page('crm-dashboard', 'Relatórios', 'Relatórios', 'manage_options', 'crm-relatorios', 'crm_render_relatorios_file');
    add_submenu_page('crm-dashboard', 'Ajustes', 'Ajustes', 'manage_options', 'crm-config', 'crm_render_config_file');
}

// 2. Função de Carregamento Segura
function crm_incluir_modulo($arquivo) {
    $caminho = plugin_dir_path(__FILE__) . $arquivo;
    if (file_exists($caminho)) {
        include_once $caminho;
    } else {
        echo "<div class='wrap'><h1>Módulo em breve</h1><p>O arquivo <b>$arquivo</b> ainda não foi criado na pasta do plugin <b>crm-juridico</b>.</p></div>";
    }
}

// 3. Mapeamento das Funções de Renderização
function crm_render_dash_file()       { crm_incluir_modulo('dashboard.php'); }
function crm_render_clientes_file()   { crm_incluir_modulo('clientes.php'); }
function crm_render_intimacoes_file() { crm_incluir_modulo('intimacoes.php'); }
function crm_render_financeiro_file() { crm_incluir_modulo('financeiro.php'); }
function crm_render_processos_file()  { crm_incluir_modulo('processos.php'); }

// Módulo Agenda (unificado conforme solicitado)
function crm_render_agenda_file()     { crm_incluir_modulo('agenda.php'); }

function crm_render_advogados_file()  { crm_incluir_modulo('advogados.php'); }

// Módulo Kanban (suporte a Drag & Drop)
function crm_render_kanban_file()     { crm_incluir_modulo('kanban.php'); }

function crm_render_documentos_file() { crm_incluir_modulo('documentos.php'); }
function crm_render_relatorios_file() { crm_incluir_modulo('relatorios.php'); }
function crm_render_config_file()     { crm_incluir_modulo('config.php'); }

/**
 * 4. SUPORTE PARA AJAX (Necessário para o Kanban funcionar)
 * Isso permite que o WordPress processe a movimentação dos cards sem erro de permissão.
 */
add_action('admin_init', 'crm_processar_ajax_interno');
function crm_processar_ajax_interno() {
    // Se houver uma ação de Kanban enviada via POST, carrega o arquivo kanban.php para processar
    if (isset($_POST['kanban_action'])) {
        $arquivo = plugin_dir_path(__FILE__) . 'kanban.php';
        if (file_exists($arquivo)) {
            include_once $arquivo;
            exit; // Interrompe a execução para retornar apenas o JSON
        }
    }
}