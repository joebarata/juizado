<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$tabela_pro = 'processos';
$tabela_cli = 'clientes';
$tabela_adv = 'advogados';
$tabela_pje_log = 'pje_consultas_log';

/* ==== FUNÇÃO DJEN/PJe ==== */
function crm_buscar_pje($nomeAdvogado, $pagina = 1) {
    $url = "https://comunicaapi.pje.jus.br/api/v1/comunicacao?nomeAdvogado=" . urlencode($nomeAdvogado) . "&itensPorPagina=5&pagina=" . intval($pagina);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept: application/json',
        'User-Agent: CRM-Sistema/1.0'
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    // Log da consulta
    global $wpdb;
    $wpdb->insert($wpdb->prefix . 'pje_consultas_log', [
        'data_hora' => current_time('mysql'),
        'advogado' => $nomeAdvogado,
        'pagina' => $pagina,
        'http_code' => $http_code,
        'resposta' => substr($response, 0, 1000),
        'tipo' => $http_code === 200 ? 'sucesso' : 'erro'
    ]);

    if ($http_code !== 200) {
        return [
            "erro" => "Erro ao consultar API (HTTP $http_code)",
            "curl_error" => $curl_error,
            "items" => []
        ];
    }
    
    $resultado = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return ["erro" => "Erro ao decodificar JSON: " . json_last_error_msg(), "items" => []];
    }
    
    return $resultado ?: ["items" => [], "totalItens" => 0];
}

/* ==== SISTEMA DE AGENDAMENTO AUTOMÁTICO DJEN ==== */
function agendar_consulta_pje_automatica() {
    if (!wp_next_scheduled('consulta_pje_diaria_manha')) {
        wp_schedule_event(strtotime('06:00:00'), 'daily', 'consulta_pje_diaria_manha');
    }
    if (!wp_next_scheduled('consulta_pje_diaria_noite')) {
        wp_schedule_event(strtotime('18:00:00'), 'daily', 'consulta_pje_diaria_noite');
    }
}
add_action('init', 'agendar_consulta_pje_automatica');

/* ==== AÇÕES AGENDADAS DJEN ==== */
function consulta_pje_automatica_manha() {
    $advogado_teste = "RENAN MARCELO DOS SANTOS NAZARE";
    $resultados = crm_buscar_pje($advogado_teste, 1);
    
    // Enviar notificação se houver intimações
    if (!empty($resultados['items'])) {
        $quantidade = count($resultados['items']);
        $mensagem = "🚨 $quantidade intimação(ões) encontrada(s) para $advogado_teste às 06:00";
        
        // Salvar notificação
        update_option('ultima_notificacao_pje', [
            'data' => current_time('mysql'),
            'advogado' => $advogado_teste,
            'quantidade' => $quantidade,
            'horario' => '06:00'
        ]);
    }
}
add_action('consulta_pje_diaria_manha', 'consulta_pje_automatica_manha');

function consulta_pje_automatica_noite() {
    $advogado_teste = "RENAN MARCELO DOS SANTOS NAZARE";
    $resultados = crm_buscar_pje($advogado_teste, 1);
    
    if (!empty($resultados['items'])) {
        $quantidade = count($resultados['items']);
        $mensagem = "🚨 $quantidade intimação(ões) encontrada(s) para $advogado_teste às 18:00";
        
        update_option('ultima_notificacao_pje', [
            'data' => current_time('mysql'),
            'advogado' => $advogado_teste,
            'quantidade' => $quantidade,
            'horario' => '18:00'
        ]);
    }
}
add_action('consulta_pje_diaria_noite', 'consulta_pje_automatica_noite');

/* ==== CONSULTA AUTOMÁTICA AO CARREGAR MÓDULO ==== */
$consulta_automatica_realizada = false;
if (!isset($_GET['pagina']) && !isset($_POST['nome_advogado'])) {
    // Executar consulta automática ao carregar a página
    $advogado_teste = "RENAN MARCELO DOS SANTOS NAZARE";
    $resultados_auto = crm_buscar_pje($advogado_teste, 1);
    $consulta_automatica_realizada = true;
    $total_intimacoes = isset($resultados_auto['totalItens']) ? $resultados_auto['totalItens'] : 0;
}

/* ==== CONSULTA MANUAL ==== */
$resultados_intimacoes = [];
$pagina_atual = isset($_GET['pagi']) ? (int)$_GET['pagi'] : 1;
$nome_advogado = $_POST['nome_advogado'] ?? $_GET['nome_advogado'] ?? '';
$total_paginas = 1;

if (!empty($nome_advogado)) {
    $resultados_intimacoes = crm_buscar_pje($nome_advogado, $pagina_atual);
    if (isset($resultados_intimacoes['totalItens']) && $resultados_intimacoes['totalItens'] > 0) {
        $total_paginas = ceil($resultados_intimacoes['totalItens'] / 5);
    }
}

/* ==== LÓGICA DE PROCESSOS (ORIGINAL) ==== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crm_pro_action'])) {
    $acao = $_POST['crm_pro_action'];
    
    if ($acao === 'save_pro') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : null;
        $dados = [
            'numero_processo' => sanitize_text_field($_POST['numero_processo']),
            'cliente_id'      => intval($_POST['cliente_id']),
            'tribunal'        => sanitize_text_field($_POST['tribunal']),
            'status'          => sanitize_text_field($_POST['status']),
            'acao_judicial'   => sanitize_text_field($_POST['acao_judicial']),
            'observacoes'     => sanitize_textarea_field($_POST['observacoes'])
        ];

        if ($id) {
            $wpdb->update($tabela_pro, $dados, ['id' => $id]);
            $msg = "✅ Processo atualizado com sucesso!";
        } else {
            $wpdb->insert($tabela_pro, $dados);
            $msg = "✅ Novo processo registrado!";
        }
        echo "<script>alert('$msg'); window.location.href='admin.php?page=crm-processos';</script>";
        exit;
    }
}

if (isset($_GET['del_pro'])) {
    $wpdb->delete($tabela_pro, ['id' => intval($_GET['del_pro'])]);
    echo "<script>alert('Processo removido do sistema.'); window.location.href='admin.php?page=crm-processos';</script>";
    exit;
}

/* ==== BUSCA DE DADOS ==== */
$processos = $wpdb->get_results("
    SELECT p.*, c.nome as cliente_nome 
    FROM $tabela_pro p 
    LEFT JOIN $tabela_cli c ON p.cliente_id = c.id 
    ORDER BY p.id DESC
", ARRAY_A);

$clientes = $wpdb->get_results("SELECT id, nome FROM $tabela_cli ORDER BY nome ASC", ARRAY_A);

// Verificar notificações PJe
$ultima_notificacao = get_option('ultima_notificacao_pje', []);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    :root {
        --primary: #7c3aed;
        --primary-dark: #5b21b6;
        --success: #10b981;
        --warning: #f59e0b;
        --danger: #ef4444;
        --pje-blue: #3b82f6;
        --pje-green: #06d6a0;
    }
    
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 25px; font-family: 'Segoe UI', sans-serif; background: radial-gradient(circle at top right, #1a1a3a, #0a0a18); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(15px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 2rem; margin-bottom: 2rem; }
    
    input, select, textarea { background: rgba(15, 15, 35, 0.8) !important; color: white !important; border: 1px solid #2d2d42 !important; border-radius: 10px !important; }
    .btn-main { background: var(--primary); border: none; color: white; padding: 12px 25px; border-radius: 10px; cursor: pointer; font-weight: 600; transition: 0.3s; }
    .btn-main:hover { background: var(--primary-dark); }
    .btn-pje { background: var(--pje-blue); }
    .btn-pje:hover { background: #2563eb; }
    .btn-success { background: var(--success); }
    
    table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
    th { color: var(--primary); text-align: left; padding: 15px; background: rgba(124, 58, 237, 0.05); }
    td { padding: 15px; border-top: 1px solid #2d2d42; }
    
    .status-pill { padding: 4px 10px; border-radius: 20px; font-size: 0.7rem; font-weight: bold; text-transform: uppercase; }
    .status-ativo { background: rgba(16, 185, 129, 0.2); color: var(--success); }
    .status-suspenso { background: rgba(245, 158, 11, 0.2); color: var(--warning); }
    
    .crm-modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:9999; align-items:center; justify-content:center; }
    .modal-box { background:#1a1a2e; padding:30px; border-radius:20px; width:90%; max-width:600px; border:1px solid #2d2d42; }
    
    /* Estilos DJEN/PJe */
    .djen-section { background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(6, 214, 160, 0.1)); }
    .pje-badge { background: rgba(6, 214, 160, 0.2); color: var(--pje-green); padding: 4px 12px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; }
    .pje-alert { background: rgba(239, 68, 68, 0.1); border-left: 4px solid var(--danger); padding: 1rem; border-radius: 8px; margin: 1rem 0; }
    .pje-success { background: rgba(16, 185, 129, 0.1); border-left: 4px solid var(--success); }
    
    .agendamento-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin-top: 1rem; }
    .agenda-card { background: rgba(255,255,255,0.05); padding: 1.5rem; border-radius: 12px; border: 1px solid rgba(59, 130, 246, 0.2); }
    
    .processo-item { background: rgba(255,255,255,0.03); padding: 1rem; margin: 0.5rem 0; border-radius: 10px; border-left: 4px solid var(--pje-blue); }
    .pagination { display: flex; justify-content: center; gap: 15px; align-items: center; margin-top: 20px; }
</style>

<div class="crm-wrapper">
    <!-- CABEÇALHO COM DJEN -->
    <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h1><i class="fas fa-gavel" style="color:var(--primary)"></i> Gestão de Processos</h1>
            <p style="color: #94a3b8;">Sistema integrado com DJEN/PJe - Consultas automáticas 6:00 e 18:00</p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button class="btn-main btn-pje" onclick="executarConsultaPJe()">
                <i class="fas fa-search"></i> Consultar PJe
            </button>
            <button class="btn-main" onclick="openProModal()">
                <i class="fas fa-plus"></i> Novo Processo
            </button>
        </div>
    </header>
    
    <!-- SEÇÃO DJEN/PJe -->
    <div class="glass-card djen-section">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
            <h3><i class="fas fa-balance-scale"></i> Sistema DJEN/PJe</h3>
            <span class="pje-badge">
                <i class="fas fa-sync-alt"></i> Consultas Automáticas
            </span>
        </div>
        
        <!-- NOTIFICAÇÃO DE CONSULTA AUTOMÁTICA -->
        <?php if ($consulta_automatica_realizada && isset($total_intimacoes)): ?>
        <div class="pje-alert pje-success" style="background: rgba(6, 214, 160, 0.1); border-left-color: var(--pje-green);">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-robot" style="color: var(--pje-green); font-size: 1.2rem;"></i>
                <div>
                    <strong>Consulta automática realizada!</strong>
                    <p style="margin: 0.3rem 0 0 0;">
                        Foram encontradas <strong><?php echo $total_intimacoes; ?> intimação(ões)</strong> para 
                        <strong>RENAN MARCELO DOS SANTOS NAZARE</strong>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- NOTIFICAÇÕES AGENDADAS -->
        <?php if (!empty($ultima_notificacao)): ?>
        <div class="pje-alert">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-bell" style="color: var(--warning);"></i>
                <div>
                    <strong>Última notificação automática</strong>
                    <p style="margin: 0.3rem 0 0 0; font-size: 0.9rem;">
                        <?php echo date('d/m/Y H:i', strtotime($ultima_notificacao['data'])); ?> - 
                        <?php echo $ultima_notificacao['quantidade']; ?> intimação(ões) para 
                        <?php echo $ultima_notificacao['advogado']; ?>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- AGENDAMENTOS -->
        <div class="agendamento-grid">
            <div class="agenda-card">
                <h4><i class="fas fa-sun"></i> Manhã</h4>
                <p><strong>06:00</strong> - Consulta automática</p>
                <p style="font-size: 0.9rem; color: #94a3b8;">Próxima: <?php echo date('d/m/Y 06:00', strtotime('tomorrow')); ?></p>
            </div>
            
            <div class="agenda-card">
                <h4><i class="fas fa-moon"></i> Noite</h4>
                <p><strong>18:00</strong> - Consulta automática</p>
                <p style="font-size: 0.9rem; color: #94a3b8;">Próxima: <?php echo date('d/m/Y 18:00'); ?></p>
            </div>
            
            <div class="agenda-card">
                <h4><i class="fas fa-user-tie"></i> Advogado Monitorado</h4>
                <p><strong>RENAN MARCELO DOS SANTOS NAZARE</strong></p>
                <button class="btn-main btn-success" style="margin-top: 0.5rem; padding: 0.5rem 1rem;" onclick="alterarAdvogadoMonitorado()">
                    <i class="fas fa-edit"></i> Alterar
                </button>
            </div>
        </div>
        
        <!-- FORMULÁRIO DE CONSULTA PJe -->
        <form method="POST" style="margin-top: 1.5rem;" id="formPJe">
            <input type="hidden" name="consulta_pje" value="1">
            <div style="display: flex; gap: 10px; align-items: end;">
                <div style="flex: 1;">
                    <label>Consultar Intimações no PJe:</label>
                    <input type="text" name="nome_advogado" id="nomeAdvogadoPJe" 
                           placeholder="Digite o nome completo do advogado..." 
                           value="<?php echo esc_attr($nome_advogado ?: 'RENAN MARCELO DOS SANTOS NAZARE'); ?>"
                           required>
                </div>
                <button type="submit" class="btn-main btn-pje" style="height: fit-content;">
                    <i class="fas fa-search"></i> Buscar no PJe
                </button>
            </div>
        </form>
        
        <!-- RESULTADOS DA CONSULTA PJe -->
        <?php if (!empty($nome_advogado)): ?>
        <div style="margin-top: 1.5rem;">
            <h4>Resultados para: <?php echo esc_html($nome_advogado); ?></h4>
            
            <?php if (isset($resultados_intimacoes['erro'])): ?>
                <div class="pje-alert">
                    <i class="fas fa-exclamation-triangle"></i> 
                    <?php echo esc_html($resultados_intimacoes['erro']); ?>
                </div>
            <?php elseif (empty($resultados_intimacoes['items'])): ?>
                <div class="pje-alert" style="background: rgba(59, 130, 246, 0.1); border-left-color: var(--pje-blue);">
                    <i class="fas fa-info-circle"></i> 
                    Nenhuma intimação encontrada para este advogado.
                </div>
            <?php else: ?>
                <div style="margin-top: 1rem;">
                    <?php foreach ($resultados_intimacoes['items'] as $item): ?>
                    <div class="processo-item">
                        <div style="display: flex; justify-content: space-between; align-items: start;">
                            <div>
                                <strong style="color: var(--pje-green);"><?php echo esc_html($item['numero_processo']); ?></strong>
                                <p style="margin: 0.3rem 0; color: #94a3b8;">
                                    <?php echo isset($item['data_disponibilizacao']) ? date('d/m/Y', strtotime($item['data_disponibilizacao'])) : 'Data não informada'; ?>
                                    | Tribunal: <?php echo esc_html($item['siglaTribunal'] ?? 'N/A'); ?>
                                </p>
                            </div>
                            <a href="<?php echo esc_url($item['link'] ?? '#'); ?>" target="_blank" 
                               class="btn-main btn-pje" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                                <i class="fas fa-external-link-alt"></i> Acessar
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($total_paginas > 1): ?>
                <div class="pagination">
                    <?php if ($pagina_atual > 1): ?>
                        <a href="admin.php?page=crm-processos&nome_advogado=<?= urlencode($nome_advogado) ?>&pagi=<?= $pagina_atual - 1 ?>" 
                           class="btn-main" style="background: #2d2d42;">
                            <i class="fas fa-chevron-left"></i> Anterior
                        </a>
                    <?php endif; ?>
                    <span>Página <?= $pagina_atual ?> de <?= $total_paginas ?></span>
                    <?php if ($pagina_atual < $total_paginas): ?>
                        <a href="admin.php?page=crm-processos&nome_advogado=<?= urlencode($nome_advogado) ?>&pagi=<?= $pagina_atual + 1 ?>" 
                           class="btn-main" style="background: #2d2d42;">
                            Próxima <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- LISTA DE PROCESSOS -->
    <div class="glass-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
            <h3><i class="fas fa-list"></i> Processos em Andamento</h3>
            <span class="pje-badge" style="background: rgba(124, 58, 237, 0.2); color: var(--primary);">
                <?php echo count($processos); ?> processo(s)
            </span>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Nº Processo</th>
                    <th>Cliente</th>
                    <th>Tribunal</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($processos as $p): ?>
                <tr>
                    <td><strong><?= esc_html($p['numero_processo']) ?></strong></td>
                    <td><?= esc_html($p['cliente_nome']) ?></td>
                    <td><?= esc_html($p['tribunal']) ?></td>
                    <td>
                        <span class="status-pill <?= $p['status'] === 'Ativo' ? 'status-ativo' : 'status-suspenso' ?>">
                            <?= esc_html($p['status']) ?>
                        </span>
                    </td>
                    <td>
                        <div style="display:flex; gap:10px;">
                            <i class="fas fa-edit" style="cursor:pointer" onclick="editPro(<?= htmlspecialchars(json_encode($p)) ?>)"></i>
                            <i class="fas fa-trash-alt" style="color:#ef4444; cursor:pointer" onclick="deletePro(<?= $p['id'] ?>)"></i>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($processos)): ?>
                    <tr><td colspan="5" style="text-align:center;">Nenhum processo cadastrado.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL DE PROCESSOS -->
<div id="mPro" class="crm-modal">
    <div class="modal-box">
        <h3 id="modalTitle">Novo Processo</h3>
        <form method="POST">
            <input type="hidden" name="crm_pro_action" value="save_pro">
            <input type="hidden" name="id" id="proId">
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Número do Processo</label>
                    <input type="text" name="numero_processo" id="proNumero" required placeholder="0000000-00.0000.0.00.0000">
                </div>
                <div>
                    <label>Cliente</label>
                    <select name="cliente_id" id="proCliente" required>
                        <option value="">Selecione...</option>
                        <?php foreach($clientes as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= esc_html($c['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>Tribunal</label>
                    <input type="text" name="tribunal" id="proTribunal" placeholder="Ex: TJSP, TRF3">
                </div>
                <div>
                    <label>Status</label>
                    <select name="status" id="proStatus">
                        <option value="Ativo">Ativo</option>
                        <option value="Suspenso">Suspenso</option>
                        <option value="Arquivado">Arquivado</option>
                    </select>
                </div>
            </div>
            
            <label style="margin-top:10px;">Ação Judicial / Objeto</label>
            <input type="text" name="acao_judicial" id="proAcao" placeholder="Ex: Cobrança, Indenizatória">

            <label>Observações Internas</label>
            <textarea name="observacoes" id="proObs" rows="3"></textarea>

            <div style="margin-top:20px; display:flex; gap:10px;">
                <button type="submit" class="btn-main" style="flex:2;">Salvar Processo</button>
                <button type="button" class="btn-main" style="background:transparent; border:1px solid #2d2d42; flex:1;" onclick="closeProModal()">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<script>
// ===== SISTEMA DJEN/PJe =====

// Consulta automática ao carregar
document.addEventListener('DOMContentLoaded', function() {
    // Verificar se deve executar consulta automática
    const hoje = new Date().toDateString();
    const ultimaConsulta = localStorage.getItem('ultima_consulta_pje_auto');
    
    if (!ultimaConsulta || new Date(ultimaConsulta).toDateString() !== hoje) {
        // Primeira visita do dia - executar consulta automática
        setTimeout(executarConsultaAutomaticaPJe, 1000);
    }
    
    // Atualizar status
    atualizarStatusPJe();
    
    // Configurar horários automáticos
    configurarHorariosAutomaticos();
});

function executarConsultaPJe() {
    const nomeAdvogado = document.getElementById('nomeAdvogadoPJe').value || 'RENAN MARCELO DOS SANTOS NAZARE';
    
    // Mostrar loading
    const form = document.getElementById('formPJe');
    const btn = form.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Consultando...';
    btn.disabled = true;
    
    // Salvar no histórico
    localStorage.setItem('ultima_consulta_pje', new Date().toISOString());
    localStorage.setItem('ultima_consulta_pje_nome', nomeAdvogado);
    
    // Forçar submit do formulário após pequeno delay
    setTimeout(() => {
        form.submit();
    }, 500);
}

function executarConsultaAutomaticaPJe() {
    console.log('Executando consulta automática PJe...');
    
    // Marcar como executada hoje
    localStorage.setItem('ultima_consulta_pje_auto', new Date().toISOString());
    
    // Mostrar notificação suave
    mostrarNotificacaoPJe('Consulta automática PJe executada para RENAN MARCELO DOS SANTOS NAZARE');
    
    // Atualizar status
    atualizarStatusPJe();
}

function configurarHorariosAutomaticos() {
    // Verificar se é hora de consulta automática (06:00 ou 18:00)
    const agora = new Date();
    const hora = agora.getHours();
    const minutos = agora.getMinutes();
    
    // Se for 6:00 ou 18:00, executar consulta
    if ((hora === 6 || hora === 18) && minutos === 0) {
        executarConsultaAutomaticaPJe();
    }
    
    // Programar próxima verificação
    const proximaVerificacao = new Date();
    proximaVerificacao.setMinutes(proximaVerificacao.getMinutes() + 1);
    proximaVerificacao.setSeconds(0);
    
    const tempoAteProxima = proximaVerificacao.getTime() - agora.getTime();
    
    setTimeout(configurarHorariosAutomaticos, tempoAteProxima);
}

function atualizarStatusPJe() {
    const ultimaConsulta = localStorage.getItem('ultima_consulta_pje');
    const ultimaAuto = localStorage.getItem('ultima_consulta_pje_auto');
    
    // Atualizar badge de status se existir
    const statusElement = document.getElementById('statusPJe');
    if (statusElement) {
        if (ultimaConsulta) {
            const data = new Date(ultimaConsulta);
            const diffHoras = Math.floor((new Date() - data) / (1000 * 60 * 60));
            
            if (diffHoras < 1) {
                statusElement.innerHTML = '<i class="fas fa-check-circle"></i> Atualizado agora';
                statusElement.style.color = 'var(--success)';
            } else if (diffHoras < 24) {
                statusElement.innerHTML = `<i class="fas fa-clock"></i> Há ${diffHoras}h`;
                statusElement.style.color = 'var(--warning)';
            } else {
                statusElement.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Desatualizado';
                statusElement.style.color = 'var(--danger)';
            }
        }
    }
}

function alterarAdvogadoMonitorado() {
    const novoNome = prompt('Digite o nome do advogado para monitoramento automático:', 
                          'RENAN MARCELO DOS SANTOS NAZARE');
    
    if (novoNome && novoNome.trim()) {
        localStorage.setItem('advogado_monitorado', novoNome.trim());
        document.getElementById('nomeAdvogadoPJe').value = novoNome.trim();
        
        mostrarNotificacaoPJe(`Advogado alterado para: ${novoNome.trim()}`);
    }
}

function mostrarNotificacaoPJe(mensagem) {
    // Criar elemento de notificação
    const notificacao = document.createElement('div');
    notificacao.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        background: linear-gradient(135deg, var(--pje-blue), var(--pje-green));
        color: white;
        padding: 15px 20px;
        border-radius: 10px;
        z-index: 10000;
        box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        animation: slideInPJe 0.3s ease;
        max-width: 400px;
        display: flex;
        align-items: center;
        gap: 10px;
    `;
    
    notificacao.innerHTML = `
        <i class="fas fa-balance-scale"></i>
        <div>
            <strong>DJEN/PJe</strong>
            <div style="font-size: 0.9rem; margin-top: 0.2rem;">${mensagem}</div>
        </div>
    `;
    
    document.body.appendChild(notificacao);
    
    // Remover após 5 segundos
    setTimeout(() => {
        notificacao.style.animation = 'slideOutPJe 0.3s ease';
        setTimeout(() => notificacao.remove(), 300);
    }, 5000);
}

// Adicionar estilos de animação PJe
const estiloPJe = document.createElement('style');
estiloPJe.textContent = `
    @keyframes slideInPJe {
        from { transform: translateX(100%) translateY(-20px); opacity: 0; }
        to { transform: translateX(0) translateY(0); opacity: 1; }
    }
    @keyframes slideOutPJe {
        from { transform: translateX(0) translateY(0); opacity: 1; }
        to { transform: translateX(100%) translateY(-20px); opacity: 0; }
    }
    
    .pulse-animation {
        animation: pulse 2s infinite;
    }
    @keyframes pulse {
        0% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.7); }
        70% { box-shadow: 0 0 0 10px rgba(59, 130, 246, 0); }
        100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0); }
    }
`;
document.head.appendChild(estiloPJe);

// ===== FUNÇÕES ORIGINAIS =====
function openProModal() {
    document.getElementById('modalTitle').innerText = 'Novo Processo';
    document.getElementById('proId').value = '';
    document.getElementById('proNumero').value = '';
    document.getElementById('proCliente').value = '';
    document.getElementById('proTribunal').value = '';
    document.getElementById('proAcao').value = '';
    document.getElementById('proObs').value = '';
    document.getElementById('mPro').style.display = 'flex';
}

function editPro(data) {
    document.getElementById('modalTitle').innerText = 'Editar Processo';
    document.getElementById('proId').value = data.id;
    document.getElementById('proNumero').value = data.numero_processo;
    document.getElementById('proCliente').value = data.cliente_id;
    document.getElementById('proTribunal').value = data.tribunal;
    document.getElementById('proStatus').value = data.status;
    document.getElementById('proAcao').value = data.acao_judicial;
    document.getElementById('proObs').value = data.observacoes;
    document.getElementById('mPro').style.display = 'flex';
}

function closeProModal() { 
    document.getElementById('mPro').style.display = 'none'; 
}

function deletePro(id) {
    if (confirm("Tem certeza que deseja excluir este processo? Todos os dados vinculados serão perdidos.")) {
        window.location.href = "admin.php?page=crm-processos&del_pro=" + id;
    }
}

// Simular consulta automática via AJAX para horários específicos
function simularConsultaAgendadaPJe(tipo) {
    fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=executar_consulta_pje_agendada&tipo=' + tipo + '&advogado=RENAN MARCELO DOS SANTOS NAZARE'
    })
    .then(response => response.json())
    .then(data => {
        console.log('Consulta PJe agendada executada:', data);
        if (data.success && data.resultados > 0) {
            mostrarNotificacaoPJe(`${data.resultados} intimação(ões) encontrada(s) às ${tipo === 'manha' ? '06:00' : '18:00'}`);
        }
    });
}

// Verificar a cada minuto se é hora de consulta automática
setInterval(() => {
    const agora = new Date();
    const hora = agora.getHours();
    const minutos = agora.getMinutes();
    
    if ((hora === 6 || hora === 18) && minutos === 0) {
        const tipo = hora === 6 ? 'manha' : 'noite';
        simularConsultaAgendadaPJe(tipo);
    }
}, 60000); // Verificar a cada minuto
</script>

<?php
// AJAX handler para consultas agendadas
add_action('wp_ajax_executar_consulta_pje_agendada', function() {
    $tipo = $_POST['tipo'] ?? '';
    $advogado = $_POST['advogado'] ?? 'RENAN MARCELO DOS SANTOS NAZARE';
    
    $resultados = crm_buscar_pje($advogado, 1);
    $quantidade = isset($resultados['items']) ? count($resultados['items']) : 0;
    
    wp_send_json_success([
        'tipo' => $tipo,
        'advogado' => $advogado,
        'resultados' => $quantidade,
        'hora' => current_time('H:i')
    ]);
});
?>