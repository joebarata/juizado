<?php
if (!defined('ABSPATH')) exit;

/**
 * Módulo de Agenda Jurídica - Sistema CRM Avançado
 * @version 4.0 - Layout Calendário ao Lado do Formulário
 */

global $wpdb;

// Tabelas do banco de dados
define('CRM_TABLE_AGENDA', $wpdb->prefix . 'agenda');
define('CRM_TABLE_CLIENTES', $wpdb->prefix . 'clientes');
define('CRM_TABLE_PROCESSOS', $wpdb->prefix . 'processos');

// Classe principal
class CRM_Agenda_Calendario {
    private $wpdb;
    
    public function __construct($wpdb) {
        $this->wpdb = $wpdb;
        $this->init_hooks();
        $this->criar_tabelas();
    }
    
    private function criar_tabelas() {
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        $charset_collate = $this->wpdb->get_charset_collate();
        
        $sql_agenda = "CREATE TABLE IF NOT EXISTS " . CRM_TABLE_AGENDA . " (
            id INT(11) NOT NULL AUTO_INCREMENT,
            titulo VARCHAR(255) NOT NULL,
            descricao TEXT,
            data_evento DATE NOT NULL,
            hora_evento TIME NOT NULL,
            cor_evento VARCHAR(20) DEFAULT '#7c3aed',
            cliente_id INT(11) DEFAULT 0,
            processo_id INT(11) DEFAULT 0,
            tipo_evento VARCHAR(50) DEFAULT 'reuniao',
            local_evento VARCHAR(255),
            status VARCHAR(50) DEFAULT 'agendado',
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            criado_por INT(11),
            PRIMARY KEY (id)
        ) $charset_collate;";
        
        dbDelta($sql_agenda);
    }
    
    private function init_hooks() {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_ajax_crm_salvar_evento', [$this, 'ajax_salvar_evento']);
        add_action('wp_ajax_crm_excluir_evento', [$this, 'ajax_excluir_evento']);
        add_action('wp_ajax_crm_buscar_eventos', [$this, 'ajax_buscar_eventos']);
        add_action('wp_ajax_crm_buscar_cliente_processos', [$this, 'ajax_buscar_cliente_processos']);
        add_action('wp_ajax_crm_atualizar_evento', [$this, 'ajax_atualizar_evento']);
    }
    
    private function sanitizar_dados($dados) {
        return [
            'titulo' => sanitize_text_field($dados['titulo'] ?? ''),
            'descricao' => wp_kses_post($dados['descricao'] ?? ''),
            'data_evento' => $this->validar_data($dados['data_evento'] ?? date('Y-m-d')),
            'hora_evento' => $this->validar_hora($dados['hora_evento'] ?? '09:00'),
            'cor_evento' => sanitize_hex_color($dados['cor_evento'] ?? '#7c3aed'),
            'cliente_id' => absint($dados['cliente_id'] ?? 0),
            'processo_id' => absint($dados['processo_id'] ?? 0),
            'tipo_evento' => sanitize_key($dados['tipo_evento'] ?? 'reuniao'),
            'local_evento' => sanitize_text_field($dados['local_evento'] ?? ''),
            'status' => 'agendado',
            'criado_por' => get_current_user_id()
        ];
    }
    
    private function validar_data($data) {
        return date('Y-m-d', strtotime($data));
    }
    
    private function validar_hora($hora) {
        return preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $hora) ? $hora : '09:00';
    }
    
    public function salvar_evento($dados) {
        $dados_sanitizados = $this->sanitizar_dados($dados);
        
        if (empty($dados_sanitizados['titulo'])) {
            return new WP_Error('titulo_vazio', 'O título do evento é obrigatório.');
        }
        
        try {
            $this->wpdb->insert(CRM_TABLE_AGENDA, $dados_sanitizados);
            return $this->wpdb->insert_id;
        } catch (Exception $e) {
            error_log('Erro ao salvar evento: ' . $e->getMessage());
            return new WP_Error('erro_banco', 'Erro ao salvar evento.');
        }
    }
    
    public function ajax_salvar_evento() {
        check_ajax_referer('crm_agenda_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissão negada.');
        }
        
        $resultado = $this->salvar_evento($_POST);
        
        if (is_wp_error($resultado)) {
            wp_send_json_error($resultado->get_error_message());
        } else {
            wp_send_json_success([
                'evento_id' => $resultado,
                'mensagem' => 'Evento salvo com sucesso!'
            ]);
        }
    }
    
    public function buscar_eventos($filtros = []) {
        $where = ['1=1'];
        $params = [];
        
        if (!empty($filtros['data_inicio'])) {
            $where[] = 'data_evento >= %s';
            $params[] = $filtros['data_inicio'];
        }
        
        if (!empty($filtros['data_fim'])) {
            $where[] = 'data_evento <= %s';
            $params[] = $filtros['data_fim'];
        }
        
        $where_clause = implode(' AND ', $where);
        
        $query = "SELECT 
                    a.*,
                    c.nome as cliente_nome,
                    c.telefone as cliente_telefone,
                    p.numero_processo
                  FROM " . CRM_TABLE_AGENDA . " a
                  LEFT JOIN " . CRM_TABLE_CLIENTES . " c ON a.cliente_id = c.id
                  LEFT JOIN " . CRM_TABLE_PROCESSOS . " p ON a.processo_id = p.id
                  WHERE {$where_clause}
                  ORDER BY a.data_evento ASC, a.hora_evento ASC";
        
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        return $this->wpdb->get_results($query, ARRAY_A);
    }
    
    public function ajax_buscar_eventos() {
        check_ajax_referer('crm_agenda_nonce', 'nonce');
        
        $filtros = [
            'data_inicio' => sanitize_text_field($_POST['data_inicio'] ?? date('Y-m-01')),
            'data_fim' => sanitize_text_field($_POST['data_fim'] ?? date('Y-m-t'))
        ];
        
        $eventos = $this->buscar_eventos($filtros);
        wp_send_json_success($eventos);
    }
    
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'crm') === false) return;
        
        // CSS
        wp_enqueue_style('fullcalendar-css', 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css', [], '6.1.8');
        wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css');
        wp_enqueue_style('select2-css', 'https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/css/select2.min.css');
        
        // JS
        wp_enqueue_script('fullcalendar-js', 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js', [], '6.1.8', true);
        wp_enqueue_script('select2-js', 'https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/select2.min.js', ['jquery'], '4.1.0', true);
        wp_enqueue_script('moment-js', 'https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js', [], '2.29.4', true);
        wp_enqueue_script('moment-locale-pt-br', 'https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/locale/pt-br.min.js', ['moment-js'], '2.29.4', true);
    }
}

// Inicializar
$crm_agenda = new CRM_Agenda_Calendario($wpdb);

// Buscar dados
$eventos = $crm_agenda->buscar_eventos([
    'data_inicio' => date('Y-m-01'),
    'data_fim' => date('Y-m-t')
]);

$clientes = $wpdb->get_results("SELECT id, nome, telefone FROM " . CRM_TABLE_CLIENTES . " ORDER BY nome", ARRAY_A);
$processos = $wpdb->get_results("SELECT id, numero_processo, cliente_id FROM " . CRM_TABLE_PROCESSOS . " ORDER BY id DESC", ARRAY_A);

$tipos_evento = [
    'reuniao' => 'Reunião',
    'audiencia' => 'Audiência',
    'sessao' => 'Sessão',
    'conciliacao' => 'Conciliação',
    'diligencia' => 'Diligência',
    'prazo' => 'Prazo Processual',
    'outro' => 'Outro'
];

$eventos_json = [];
foreach ($eventos as $evento) {
    $eventos_json[] = [
        'id' => $evento['id'],
        'title' => $evento['titulo'],
        'start' => $evento['data_evento'] . 'T' . $evento['hora_evento'],
        'color' => $evento['cor_evento'],
        'extendedProps' => [
            'cliente' => $evento['cliente_nome'],
            'processo' => $evento['numero_processo'],
            'descricao' => $evento['descricao'],
            'tipo' => $evento['tipo_evento'],
            'local' => $evento['local_evento'],
            'status' => $evento['status']
        ]
    ];
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda Jurídica - Calendário Avançado</title>
    <style>
        :root {
            --primary: #7c3aed;
            --primary-dark: #6d28d9;
            --primary-light: #a78bfa;
            --dark: #0f172a;
            --dark-light: #1e293b;
            --darker: #020617;
            --light: #f8fafc;
            --border: #334155;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --text: #e2e8f0;
            --text-muted: #94a3b8;
            --card-bg: rgba(30, 41, 59, 0.7);
            --card-border: rgba(124, 58, 237, 0.2);
            --shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            --radius: 12px;
            --radius-sm: 8px;
            --glass: rgba(30, 41, 59, 0.85);
            --blur: blur(10px);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, var(--darker) 0%, var(--dark) 100%);
            color: var(--text);
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        .crm-container {
            padding: 20px;
            max-width: 100%;
        }
        
        /* Header */
        .crm-header {
            background: linear-gradient(135deg, rgba(124, 58, 237, 0.1) 0%, rgba(124, 58, 237, 0.05) 100%);
            backdrop-filter: var(--blur);
            border: 1px solid var(--card-border);
            border-radius: var(--radius);
            padding: 25px;
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }
        
        .crm-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--primary), transparent);
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            z-index: 2;
        }
        
        .header-title h1 {
            font-size: 2.2rem;
            font-weight: 800;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 5px;
        }
        
        .header-title p {
            color: var(--text-muted);
            font-size: 1rem;
        }
        
        .header-actions {
            display: flex;
            gap: 12px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: var(--card-bg);
            backdrop-filter: var(--blur);
            border: 1px solid var(--card-border);
            border-radius: var(--radius);
            padding: 20px;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
            box-shadow: var(--shadow);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(180deg, var(--primary), transparent);
        }
        
        .stat-icon {
            width: 45px;
            height: 45px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 1.3rem;
        }
        
        .stat-value {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--primary);
            line-height: 1;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: var(--text-muted);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Main Layout - Calendário ao lado do formulário */
        .main-grid {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 25px;
            height: calc(100vh - 300px);
            min-height: 700px;
        }
        
        @media (max-width: 1200px) {
            .main-grid {
                grid-template-columns: 1fr;
                height: auto;
                min-height: auto;
            }
        }
        
        /* Calendário Grande */
        .calendar-container {
            background: var(--card-bg);
            backdrop-filter: var(--blur);
            border: 1px solid var(--card-border);
            border-radius: var(--radius);
            padding: 20px;
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            height: 100%;
        }
        
        .calendar-container:hover {
            border-color: var(--primary);
            box-shadow: var(--shadow);
        }
        
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        
        .calendar-title {
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .calendar-views {
            display: flex;
            gap: 8px;
            background: rgba(15, 23, 42, 0.7);
            border-radius: var(--radius-sm);
            padding: 4px;
        }
        
        .calendar-view-btn {
            padding: 8px 16px;
            border: none;
            background: transparent;
            color: var(--text-muted);
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .calendar-view-btn:hover {
            color: var(--text);
            background: rgba(124, 58, 237, 0.1);
        }
        
        .calendar-view-btn.active {
            background: var(--primary);
            color: white;
        }
        
        .calendar-wrapper {
            flex: 1;
            min-height: 0;
        }
        
        #calendar {
            height: 100%;
            width: 100%;
        }
        
        /* Form Container */
        .form-container {
            background: var(--card-bg);
            backdrop-filter: var(--blur);
            border: 1px solid var(--card-border);
            border-radius: var(--radius);
            padding: 25px;
            transition: var(--transition);
            height: fit-content;
            position: sticky;
            top: 20px;
            overflow-y: auto;
            max-height: calc(100vh - 250px);
        }
        
        .form-container:hover {
            border-color: var(--primary);
            box-shadow: var(--shadow);
        }
        
        .form-title {
            font-size: 1.3rem;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Form Elements */
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 6px;
            color: var(--text-muted);
            font-size: 0.85rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .form-input, .form-select, .form-textarea {
            width: 100%;
            background: rgba(15, 23, 42, 0.7);
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            padding: 12px;
            color: var(--text);
            font-size: 0.9rem;
            transition: var(--transition);
        }
        
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1);
        }
        
        .form-textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        
        /* Color Picker */
        .color-picker-container {
            position: relative;
        }
        
        .color-preview {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            width: 28px;
            height: 28px;
            border-radius: 6px;
            border: 2px solid var(--border);
            cursor: pointer;
        }
        
        /* Buttons */
        .btn {
            padding: 12px 20px;
            border-radius: var(--radius-sm);
            border: none;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(124, 58, 237, 0.4);
        }
        
        .btn-secondary {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-secondary:hover {
            background: var(--primary);
            color: white;
        }
        
        .btn-full {
            width: 100%;
        }
        
        /* FullCalendar Customization */
        .fc {
            height: 100% !important;
        }
        
        .fc-theme-standard {
            background: transparent !important;
            height: 100% !important;
        }
        
        .fc-theme-standard td, .fc-theme-standard th {
            border-color: var(--border) !important;
        }
        
        .fc-col-header-cell {
            background: rgba(15, 23, 42, 0.7) !important;
            color: var(--text) !important;
            border: none !important;
            padding: 10px !important;
            font-weight: 600;
        }
        
        .fc-daygrid-day {
            background: rgba(15, 23, 42, 0.3) !important;
            border-color: var(--border) !important;
        }
        
        .fc-day-today {
            background: rgba(124, 58, 237, 0.1) !important;
        }
        
        .fc-button-primary {
            background: var(--primary) !important;
            border-color: var(--primary) !important;
            color: white !important;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        
        .fc-button-primary:hover {
            background: var(--primary-dark) !important;
            border-color: var(--primary-dark) !important;
        }
        
        .fc-button-active {
            background: var(--primary-dark) !important;
            border-color: var(--primary-dark) !important;
        }
        
        .fc-event {
            border: none !important;
            border-radius: 6px !important;
            padding: 4px 8px !important;
            margin: 2px !important;
            transition: var(--transition) !important;
        }
        
        .fc-event:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.9);
            backdrop-filter: blur(10px);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .modal-content {
            background: var(--card-bg);
            backdrop-filter: var(--blur);
            border: 1px solid var(--card-border);
            border-radius: var(--radius);
            padding: 30px;
            width: 90%;
            max-width: 500px;
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        
        .modal-title {
            font-size: 1.3rem;
            color: var(--primary);
        }
        
        .close-modal {
            background: transparent;
            border: none;
            color: var(--text-muted);
            font-size: 1.5rem;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .close-modal:hover {
            color: var(--danger);
        }
        
        /* Notifications */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: var(--radius);
            backdrop-filter: var(--blur);
            border: 1px solid;
            z-index: 10001;
            animation: slideInRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
            max-width: 350px;
        }
        
        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(100%);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        .notification.success {
            background: rgba(16, 185, 129, 0.1);
            border-color: var(--success);
            color: var(--success);
        }
        
        .notification.error {
            background: rgba(239, 68, 68, 0.1);
            border-color: var(--danger);
            color: var(--danger);
        }
        
        /* Select2 Customization */
        .select2-container--default .select2-selection--single {
            background: rgba(15, 23, 42, 0.7) !important;
            border: 1px solid var(--border) !important;
            border-radius: var(--radius-sm) !important;
            height: 42px !important;
        }
        
        .select2-container--default .select2-selection__rendered {
            color: var(--text) !important;
            line-height: 42px !important;
            padding-left: 12px !important;
        }
        
        .select2-dropdown {
            background: var(--dark-light) !important;
            border: 1px solid var(--border) !important;
            border-radius: var(--radius-sm) !important;
        }
        
        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .crm-container {
                padding: 15px;
            }
            
            .header-content {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .header-title h1 {
                font-size: 1.8rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .main-grid {
                gap: 15px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="crm-container">
        <!-- Header -->
        <div class="crm-header">
            <div class="header-content">
                <div class="header-title">
                    <h1><i class="fas fa-calendar-alt"></i> Agenda Jurídica</h1>
                    <p>Sistema de gestão de compromissos com calendário integrado</p>
                </div>
                <div class="header-actions">
                    <button class="btn btn-secondary" onclick="exportarCalendario()">
                        <i class="fas fa-download"></i> Exportar
                    </button>
                    <button class="btn btn-primary" onclick="abrirModalNovoEvento()">
                        <i class="fas fa-plus"></i> Novo Evento
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Statistics -->
        <div class="stats-grid">
            <?php
            $eventos_hoje = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM " . CRM_TABLE_AGENDA . " 
                WHERE data_evento = %s AND status = 'agendado'",
                date('Y-m-d')
            ));
            
            $eventos_semana = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM " . CRM_TABLE_AGENDA . " 
                WHERE data_evento BETWEEN %s AND %s 
                AND status = 'agendado'",
                date('Y-m-d'),
                date('Y-m-d', strtotime('+7 days'))
            ));
            
            $total_eventos = $wpdb->get_var("SELECT COUNT(*) FROM " . CRM_TABLE_AGENDA . " WHERE status = 'agendado'");
            $total_clientes = $wpdb->get_var("SELECT COUNT(*) FROM " . CRM_TABLE_CLIENTES);
            ?>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="stat-value"><?php echo $eventos_hoje; ?></div>
                <div class="stat-label">Eventos Hoje</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-week"></i>
                </div>
                <div class="stat-value"><?php echo $eventos_semana; ?></div>
                <div class="stat-label">Próximos 7 Dias</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="stat-value"><?php echo $total_eventos; ?></div>
                <div class="stat-label">Total Agendados</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value"><?php echo $total_clientes; ?></div>
                <div class="stat-label">Clientes</div>
            </div>
        </div>
        
        <!-- Main Content - Calendário ao lado do Formulário -->
        <div class="main-grid">
            <!-- Calendário Grande com Visualizações -->
            <div class="calendar-container">
                <div class="calendar-header">
                    <div class="calendar-title">
                        <i class="fas fa-calendar"></i>
                        <span id="calendarPeriod">Calendário</span>
                    </div>
                    <div class="calendar-views">
                        <button class="calendar-view-btn active" onclick="mudarVisualizacao('dayGridMonth')">
                            <i class="fas fa-calendar-alt"></i> Mês
                        </button>
                        <button class="calendar-view-btn" onclick="mudarVisualizacao('timeGridWeek')">
                            <i class="fas fa-calendar-week"></i> Semana
                        </button>
                        <button class="calendar-view-btn" onclick="mudarVisualizacao('timeGridDay')">
                            <i class="fas fa-calendar-day"></i> Dia
                        </button>
                        <button class="calendar-view-btn" onclick="mudarVisualizacao('listMonth')">
                            <i class="fas fa-list"></i> Lista
                        </button>
                    </div>
                </div>
                <div class="calendar-wrapper">
                    <div id="calendar"></div>
                </div>
            </div>
            
            <!-- Formulário de Novo Compromisso -->
            <div class="form-container">
                <h3 class="form-title">
                    <i class="fas fa-calendar-plus"></i> Novo Compromisso
                </h3>
                
                <form id="formEventoRapido" method="POST">
                    <?php wp_nonce_field('crm_agenda_nonce', 'nonce'); ?>
                    <input type="hidden" name="action" value="crm_salvar_evento">
                    
                    <div class="form-group">
                        <label class="form-label">Título do Evento *</label>
                        <input type="text" name="titulo" class="form-input" placeholder="Ex: Audiência - Processo XYZ" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Data *</label>
                            <input type="date" name="data_evento" class="form-input" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Hora *</label>
                            <input type="time" name="hora_evento" class="form-input" value="09:00" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Tipo de Evento</label>
                        <select name="tipo_evento" class="form-select">
                            <?php foreach($tipos_evento as $valor => $nome): ?>
                                <option value="<?php echo esc_attr($valor); ?>">
                                    <?php echo esc_html($nome); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Cliente</label>
                        <select name="cliente_id" id="clienteSelect" class="form-select" style="width: 100%">
                            <option value="">Selecione um cliente...</option>
                            <?php foreach($clientes as $c): ?>
                                <option value="<?php echo $c['id']; ?>">
                                    <?php echo esc_html($c['nome']); ?>
                                    <?php if($c['telefone']): ?> - <?php echo esc_html($c['telefone']); ?><?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group" id="processoContainer" style="display: none;">
                        <label class="form-label">Processo Relacionado</label>
                        <select name="processo_id" id="processoSelect" class="form-select" style="width: 100%">
                            <option value="">Selecione um processo...</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Local do Evento</label>
                        <input type="text" name="local_evento" class="form-input" placeholder="Ex: Fórum Central - Sala 205">
                    </div>
                    
                    <div class="form-group color-picker-container">
                        <label class="form-label">Cor do Evento</label>
                        <input type="color" name="cor_evento" class="form-input" value="#7c3aed" style="padding: 5px; height: 45px;">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Descrição</label>
                        <textarea name="descricao" class="form-textarea" placeholder="Detalhes importantes..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-full" id="btnSalvarEvento">
                        <i class="fas fa-save"></i> Salvar Evento
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal Event Details -->
    <div class="modal" id="modalDetalhes">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-calendar-check"></i> Detalhes do Evento</h3>
                <button class="close-modal" onclick="fecharModal()">&times;</button>
            </div>
            <div id="modalConteudo"></div>
            <div style="display: flex; gap: 12px; margin-top: 20px;">
                <button class="btn btn-secondary" onclick="editarEvento()" style="flex: 1;">
                    <i class="fas fa-edit"></i> Editar
                </button>
                <button class="btn btn-primary" onclick="fecharModal()" style="flex: 1;">
                    <i class="fas fa-times"></i> Fechar
                </button>
            </div>
        </div>
    </div>
    
    <script>
    // Variáveis globais
    let calendar;
    let currentEventId = null;
    let currentView = 'dayGridMonth';
    
    // Inicializar quando o DOM estiver pronto
    document.addEventListener('DOMContentLoaded', function() {
        // Inicializar Select2
        jQuery('#clienteSelect').select2({
            placeholder: "Selecione um cliente...",
            allowClear: true,
            width: '100%'
        });
        
        jQuery('#processoSelect').select2({
            placeholder: "Selecione um processo...",
            allowClear: true,
            width: '100%'
        });
        
        // Event listener para mudança de cliente
        jQuery('#clienteSelect').on('change', function() {
            const clienteId = this.value;
            const container = document.getElementById('processoContainer');
            
            if (clienteId) {
                container.style.display = 'block';
                carregarProcessosCliente(clienteId);
            } else {
                container.style.display = 'none';
                jQuery('#processoSelect').empty().append(
                    '<option value="">Selecione um processo...</option>'
                ).trigger('change');
            }
        });
        
        // Inicializar calendário
        initCalendar();
        
        // Configurar envio do formulário via AJAX
        document.getElementById('formEventoRapido').addEventListener('submit', function(e) {
            e.preventDefault();
            salvarEvento();
        });
        
        // Atualizar período do calendário
        atualizarPeriodoCalendario();
    });
    
    // Inicializar FullCalendar
    function initCalendar() {
        const calendarEl = document.getElementById('calendar');
        
        calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: currentView,
            locale: 'pt-br',
            headerToolbar: {
                left: 'prev,next',
                center: 'title',
                right: ''
            },
            firstDay: 0,
            navLinks: true,
            editable: true,
            selectable: true,
            selectMirror: true,
            dayMaxEvents: 4,
            events: <?php echo json_encode($eventos_json); ?>,
            
            eventClick: function(info) {
                currentEventId = info.event.id;
                carregarDetalhesEvento(info.event.id);
                document.getElementById('modalDetalhes').style.display = 'flex';
            },
            
            select: function(info) {
                // Preencher formulário com data/hora selecionada
                document.querySelector('input[name="data_evento"]').value = info.startStr.substring(0, 10);
                document.querySelector('input[name="hora_evento"]').value = info.startStr.substring(11, 16);
                
                // Focar no título
                document.querySelector('input[name="titulo"]').focus();
            },
            
            eventDrop: function(info) {
                atualizarEventoDragDrop(info.event);
            },
            
            datesSet: function(info) {
                atualizarPeriodoCalendario(info.view.type);
            },
            
            eventDidMount: function(info) {
                // Tooltip
                const tooltipContent = `
                    <div style="padding: 8px; max-width: 300px;">
                        <strong style="color: ${info.event.backgroundColor}">${info.event.title}</strong><br>
                        ${info.event.extendedProps.cliente ? '<span style="color: #94a3b8">Cliente: ' + info.event.extendedProps.cliente + '</span><br>' : ''}
                        ${info.event.extendedProps.tipo ? '<span style="color: #94a3b8">Tipo: ' + info.event.extendedProps.tipo + '</span><br>' : ''}
                        ${info.event.extendedProps.local ? '<span style="color: #94a3b8">Local: ' + info.event.extendedProps.local + '</span>' : ''}
                    </div>
                `;
                
                info.el.setAttribute('title', info.event.title);
            }
        });
        
        calendar.render();
    }
    
    // Mudar visualização do calendário
    function mudarVisualizacao(viewType) {
        // Atualizar botões ativos
        document.querySelectorAll('.calendar-view-btn').forEach(btn => {
            btn.classList.remove('active');
        });
        
        event.target.classList.add('active');
        
        // Mudar visualização
        calendar.changeView(viewType);
        currentView = viewType;
        atualizarPeriodoCalendario(viewType);
    }
    
    // Atualizar período exibido no calendário
    function atualizarPeriodoCalendario(viewType) {
        if (!calendar) return;
        
        const view = calendar.view;
        const title = view.title;
        document.getElementById('calendarPeriod').textContent = title;
    }
    
    // Carregar processos do cliente
    function carregarProcessosCliente(clienteId) {
        if (!clienteId) return;
        
        jQuery.ajax({
            url: '<?php echo admin_url("admin-ajax.php"); ?>',
            type: 'POST',
            data: {
                action: 'crm_buscar_cliente_processos',
                nonce: '<?php echo wp_create_nonce("crm_agenda_nonce"); ?>',
                cliente_id: clienteId
            },
            success: function(response) {
                if (response.success) {
                    const select = jQuery('#processoSelect');
                    select.empty().append('<option value="">Selecione um processo...</option>');
                    
                    if (response.data && response.data.length > 0) {
                        response.data.forEach(function(processo) {
                            const option = new Option(
                                (processo.numero_processo || 'Processo #' + processo.id),
                                processo.id
                            );
                            select.append(option);
                        });
                    }
                    
                    select.trigger('change');
                }
            }
        });
    }
    
    // Salvar evento
    function salvarEvento() {
        const form = document.getElementById('formEventoRapido');
        const formData = new FormData(form);
        const btn = document.getElementById('btnSalvarEvento');
        const originalText = btn.innerHTML;
        
        // Validação
        const titulo = form.querySelector('input[name="titulo"]').value.trim();
        if (!titulo) {
            mostrarNotificacao('Por favor, informe o título do evento.', 'error');
            form.querySelector('input[name="titulo"]').focus();
            return;
        }
        
        // Mostrar loading
        btn.innerHTML = '<span class="loading"></span> Salvando...';
        btn.disabled = true;
        
        // Enviar via AJAX
        fetch('<?php echo admin_url("admin-ajax.php"); ?>', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                mostrarNotificacao('Evento salvo com sucesso!', 'success');
                
                // Adicionar evento ao calendário
                const dataEvento = form.querySelector('input[name="data_evento"]').value;
                const horaEvento = form.querySelector('input[name="hora_evento"]').value;
                const corEvento = form.querySelector('input[name="cor_evento"]').value;
                
                calendar.addEvent({
                    id: data.evento_id,
                    title: titulo,
                    start: dataEvento + 'T' + horaEvento,
                    color: corEvento,
                    extendedProps: {
                        cliente: form.querySelector('#clienteSelect option:selected').text,
                        tipo: form.querySelector('select[name="tipo_evento"] option:selected').text,
                        local: form.querySelector('input[name="local_evento"]').value,
                        descricao: form.querySelector('textarea[name="descricao"]').value
                    }
                });
                
                // Limpar formulário
                form.reset();
                document.querySelector('input[name="data_evento"]').value = '<?php echo date("Y-m-d"); ?>';
                document.querySelector('input[name="hora_evento"]').value = '09:00';
                document.querySelector('input[name="cor_evento"]').value = '#7c3aed';
                
                jQuery('#clienteSelect').val('').trigger('change');
                jQuery('#processoSelect').empty().append(
                    '<option value="">Selecione um processo...</option>'
                ).trigger('change');
                document.getElementById('processoContainer').style.display = 'none';
                
            } else {
                mostrarNotificacao(data.data || 'Erro ao salvar evento', 'error');
            }
        })
        .catch(error => {
            mostrarNotificacao('Erro de conexão', 'error');
            console.error('Erro:', error);
        })
        .finally(() => {
            // Restaurar botão
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }
    
    // Carregar detalhes do evento
    function carregarDetalhesEvento(eventoId) {
        jQuery.ajax({
            url: '<?php echo admin_url("admin-ajax.php"); ?>',
            type: 'POST',
            data: {
                action: 'crm_buscar_eventos',
                nonce: '<?php echo wp_create_nonce("crm_agenda_nonce"); ?>',
                evento_id: eventoId
            },
            success: function(response) {
                if (response.success && response.data && response.data.length > 0) {
                    const evento = response.data[0];
                    const tipoEvento = <?php echo json_encode($tipos_evento); ?>[evento.tipo_evento] || evento.tipo_evento;
                    
                    const html = `
                        <div style="background: rgba(15, 23, 42, 0.5); padding: 20px; border-radius: 10px; border-left: 4px solid ${evento.cor_evento}">
                            <h4 style="margin-top: 0; color: ${evento.cor_evento}">${evento.titulo}</h4>
                            
                            <div style="display: grid; gap: 12px; margin: 15px 0;">
                                <div>
                                    <strong><i class="far fa-calendar"></i> Data:</strong><br>
                                    ${formatarData(evento.data_evento)}
                                </div>
                                <div>
                                    <strong><i class="far fa-clock"></i> Hora:</strong><br>
                                    ${evento.hora_evento}
                                </div>
                                <div>
                                    <strong><i class="fas fa-tag"></i> Tipo:</strong><br>
                                    ${tipoEvento}
                                </div>
                                ${evento.local_evento ? `
                                <div>
                                    <strong><i class="fas fa-map-marker-alt"></i> Local:</strong><br>
                                    ${evento.local_evento}
                                </div>
                                ` : ''}
                                ${evento.cliente_nome ? `
                                <div>
                                    <strong><i class="fas fa-user-tie"></i> Cliente:</strong><br>
                                    ${evento.cliente_nome}
                                </div>
                                ` : ''}
                                ${evento.numero_processo ? `
                                <div>
                                    <strong><i class="fas fa-gavel"></i> Processo:</strong><br>
                                    ${evento.numero_processo}
                                </div>
                                ` : ''}
                                ${evento.descricao ? `
                                <div>
                                    <strong><i class="fas fa-sticky-note"></i> Descrição:</strong><br>
                                    ${evento.descricao}
                                </div>
                                ` : ''}
                            </div>
                        </div>
                    `;
                    
                    document.getElementById('modalConteudo').innerHTML = html;
                }
            }
        });
    }
    
    // Editar evento
    function editarEvento() {
        if (!currentEventId) return;
        
        // Buscar dados do evento
        jQuery.ajax({
            url: '<?php echo admin_url("admin-ajax.php"); ?>',
            type: 'POST',
            data: {
                action: 'crm_buscar_eventos',
                nonce: '<?php echo wp_create_nonce("crm_agenda_nonce"); ?>',
                evento_id: currentEventId
            },
            success: function(response) {
                if (response.success && response.data && response.data.length > 0) {
                    const evento = response.data[0];
                    
                    // Preencher formulário
                    document.querySelector('input[name="titulo"]').value = evento.titulo;
                    document.querySelector('input[name="data_evento"]').value = evento.data_evento;
                    document.querySelector('input[name="hora_evento"]').value = evento.hora_evento;
                    document.querySelector('select[name="tipo_evento"]').value = evento.tipo_evento;
                    document.querySelector('input[name="local_evento"]').value = evento.local_evento;
                    document.querySelector('input[name="cor_evento"]').value = evento.cor_evento;
                    document.querySelector('textarea[name="descricao"]').value = evento.descricao || '';
                    
                    if (evento.cliente_id) {
                        jQuery('#clienteSelect').val(evento.cliente_id).trigger('change');
                    }
                    
                    fecharModal();
                    
                    // Scroll até o formulário
                    document.querySelector('.form-container').scrollIntoView({ 
                        behavior: 'smooth' 
                    });
                    
                    mostrarNotificacao('Evento carregado para edição. Atualize os dados e salve.', 'success');
                }
            }
        });
    }
    
    // Atualizar evento via drag & drop
    function atualizarEventoDragDrop(event) {
        jQuery.ajax({
            url: '<?php echo admin_url("admin-ajax.php"); ?>',
            type: 'POST',
            data: {
                action: 'crm_atualizar_evento',
                nonce: '<?php echo wp_create_nonce("crm_agenda_nonce"); ?>',
                evento_id: event.id,
                data_evento: event.startStr.substring(0, 10),
                hora_evento: event.startStr.substring(11, 16)
            },
            success: function(response) {
                if (!response.success) {
                    event.revert();
                    mostrarNotificacao('Erro ao atualizar evento', 'error');
                } else {
                    mostrarNotificacao('Evento atualizado!', 'success');
                }
            },
            error: function() {
                event.revert();
                mostrarNotificacao('Erro de conexão', 'error');
            }
        });
    }
    
    // Exportar calendário
    function exportarCalendario() {
        const hoje = new Date();
        const dataFormatada = hoje.toISOString().split('T')[0].replace(/-/g, '');
        
        // Criar conteúdo ICS simples
        const eventos = calendar.getEvents();
        let icsContent = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Agenda Jurídica//PT-BR',
            'CALSCALE:GREGORIAN'
        ];
        
        eventos.forEach(evento => {
            icsContent.push(
                'BEGIN:VEVENT',
                `DTSTART:${evento.start.toISOString().replace(/[-:]/g, '').split('.')[0]}`,
                `DTEND:${evento.end ? evento.end.toISOString().replace(/[-:]/g, '').split('.')[0] : evento.start.toISOString().replace(/[-:]/g, '').split('.')[0]}`,
                `SUMMARY:${evento.title}`,
                `DESCRIPTION:${evento.extendedProps.descricao || ''}`,
                `LOCATION:${evento.extendedProps.local || ''}`,
                'END:VEVENT'
            );
        });
        
        icsContent.push('END:VCALENDAR');
        
        // Criar blob e download
        const blob = new Blob([icsContent.join('\r\n')], { type: 'text/calendar' });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `agenda-juridica-${dataFormatada}.ics`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
        
        mostrarNotificacao('Calendário exportado com sucesso!', 'success');
    }
    
    // Funções auxiliares
    function formatarData(dataString) {
        const partes = dataString.split('-');
        if (partes.length === 3) {
            return `${partes[2]}/${partes[1]}/${partes[0]}`;
        }
        return dataString;
    }
    
    function fecharModal() {
        document.getElementById('modalDetalhes').style.display = 'none';
        currentEventId = null;
    }
    
    function mostrarNotificacao(mensagem, tipo) {
        const notification = document.createElement('div');
        notification.className = `notification ${tipo}`;
        notification.innerHTML = `
            <i class="fas fa-${tipo === 'success' ? 'check-circle' : 'exclamation-triangle'}"></i>
            <span>${mensagem}</span>
        `;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            notification.style.animation = 'slideInRight 0.3s ease reverse';
            setTimeout(() => notification.remove(), 300);
        }, 3000);
    }
    
    function abrirModalNovoEvento() {
        // Scroll até o formulário
        document.querySelector('.form-container').scrollIntoView({ 
            behavior: 'smooth' 
        });
        
        // Focar no título
        document.querySelector('input[name="titulo"]').focus();
    }
    
    // Fechar modal com ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            fecharModal();
        }
    });
    
    // Fechar modal clicando fora
    window.onclick = function(event) {
        const modal = document.getElementById('modalDetalhes');
        if (event.target === modal) {
            fecharModal();
        }
    };
    </script>
</body>
</html>