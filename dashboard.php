<?php
if (!defined('ABSPATH')) exit; 

global $wpdb;
$current_user = wp_get_current_user();

// Coleta de dados reais das suas tabelas
$c_total = $wpdb->get_var("SELECT COUNT(*) FROM clientes") ?? 0;
$p_total = $wpdb->get_var("SELECT COUNT(*) FROM processos") ?? 0;
$l_total = $wpdb->get_var("SELECT COUNT(*) FROM kanban_leads") ?? 0;
$e_hoje = $wpdb->get_var("SELECT COUNT(*) FROM agenda WHERE data_evento = CURDATE()") ?? 0;

// Busca de processos por status para o gráfico
$processos_status = $wpdb->get_results("SELECT status, COUNT(*) as total FROM processos GROUP BY status", ARRAY_A);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    
    .crm-wrapper { 
        --primary: #7c3aed; 
        --secondary: #06d6a0; 
        --accent: #f59e0b; 
        --danger: #ef4444;
        --info: #3b82f6;
        --text: #e2e8f0; 
        --card-bg: rgba(30, 30, 50, 0.6);
        color: var(--text); 
        padding: 25px; 
        font-family: 'Segoe UI', Roboto, sans-serif; 
        background: radial-gradient(circle at top right, #1a1a3a, #0a0a18);
        min-height: 100vh; 
    }

    .glass-card { 
        background: var(--card-bg); 
        backdrop-filter: blur(15px); 
        border: 1px solid rgba(255, 255, 255, 0.1); 
        border-radius: 20px; 
        padding: 1.8rem; 
        margin-bottom: 1.5rem; 
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
    }

    /* Título das Seções */
    .section-title {
        font-size: 1.2rem;
        font-weight: 600;
        margin-bottom: 1.5rem;
        display: flex;
        align-items: center;
        gap: 10px;
        color: #fff;
    }

    /* Grid de Ações Rápidas - 5 por linha no desktop */
    .quick-actions { 
        display: grid; 
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); 
        gap: 1.2rem; 
    }

    .action-btn { 
        position: relative;
        background: rgba(255, 255, 255, 0.03); 
        padding: 1.5rem 1rem; 
        border-radius: 18px; 
        text-align: center; 
        color: #fff !important; 
        text-decoration: none !important; 
        border: 1px solid rgba(255, 255, 255, 0.08); 
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }

    .action-btn:hover { 
        background: rgba(124, 58, 237, 0.1); 
        transform: translateY(-8px);
        border-color: var(--primary);
        box-shadow: 0 15px 30px rgba(124, 58, 237, 0.2);
    }

    /* Ícones com cores específicas */
    .action-btn i { font-size: 2rem; margin-bottom: 12px; transition: 0.3s; }
    .btn-cli i { color: var(--secondary); }
    .btn-int i { color: var(--info); }
    .btn-pro i { color: var(--primary); }
    .btn-age i { color: var(--accent); }
    .btn-adv i { color: #ff4d94; }
    .btn-fin i { color: #2ecc71; }
    .btn-kan i { color: #3498db; }
    .btn-doc i { color: #e67e22; }
    .btn-rel i { color: #9b59b6; }
    .btn-con i { color: #95a5a6; }

    .action-btn span { font-size: 0.95rem; font-weight: 500; letter-spacing: 0.5px; }

    /* Estatísticas */
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; }
    .stat-card { text-align: center; border-bottom: 4px solid transparent; }
    .stat-card.primary { border-color: var(--primary); }
    .stat-value { font-size: 2.8rem; font-weight: 800; line-height: 1; margin: 10px 0; background: linear-gradient(to bottom, #fff, #888); -webkit-background-clip: text; background-clip: text; color: transparent; }

    @media (max-width: 600px) {
        .quick-actions { grid-template-columns: 1fr 1fr; }
    }
</style>

<div class="crm-wrapper">
    <header style="margin-bottom: 2.5rem;">
        <h1 style="font-weight: 700; letter-spacing: -1px;">Gestão do Escritório</h1>
        <p style="color: #94a3b8;">Olá, <span style="color: var(--secondary);"><?= $current_user->display_name ?></span>. O que deseja fazer hoje?</p>
    </header>

    <div class="glass-card">
        <div class="section-title"><i class="fas fa-rocket" style="color: var(--accent);"></i> Ações de Acesso Rápido</div>
        
        <div class="quick-actions">
            <a href="admin.php?page=crm-clientes" class="action-btn btn-cli">
                <i class="fas fa-users"></i>
                <span>Clientes</span>
            </a>
            <a href="admin.php?page=crm-intimacoes" class="action-btn btn-int">
                <i class="fas fa-bell"></i>
                <span>Intimações</span>
            </a>
            <a href="admin.php?page=crm-processos" class="action-btn btn-pro">
                <i class="fas fa-gavel"></i>
                <span>Processos</span>
            </a>
            <a href="admin.php?page=crm-agenda" class="action-btn btn-age">
                <i class="fas fa-calendar-alt"></i>
                <span>Agenda</span>
            </a>
            <a href="admin.php?page=crm-advogados" class="action-btn btn-adv">
                <i class="fas fa-user-tie"></i>
                <span>Equipe</span>
            </a>

            <a href="admin.php?page=crm-financeiro" class="action-btn btn-fin">
                <i class="fas fa-hand-holding-usd"></i>
                <span>Financeiro</span>
            </a>
            <a href="admin.php?page=crm-kanban" class="action-btn btn-kan">
                <i class="fas fa-columns"></i>
                <span>Fluxo Leads</span>
            </a>
            <a href="admin.php?page=crm-documentos" class="action-btn btn-doc">
                <i class="fas fa-file-signature"></i>
                <span>Modelos</span>
            </a>
            <a href="admin.php?page=crm-relatorios" class="action-btn btn-rel">
                <i class="fas fa-chart-line"></i>
                <span>Relatórios</span>
            </a>
            <a href="admin.php?page=crm-config" class="action-btn btn-con">
                <i class="fas fa-cog"></i>
                <span>Ajustes</span>
            </a>
        </div>
    </div>

    <div class="stats-grid">
        <div class="glass-card stat-card primary">
            <span class="label-muted">Clientes Totais</span>
            <div class="stat-value"><?= $c_total ?></div>
        </div>
        <div class="glass-card stat-card" style="border-color: var(--secondary);">
            <span class="label-muted">Processos Ativos</span>
            <div class="stat-value"><?= $p_total ?></div>
        </div>
        <div class="glass-card stat-card" style="border-color: var(--accent);">
            <span class="label-muted">Leads Pendentes</span>
            <div class="stat-value"><?= $l_total ?></div>
        </div>
        <div class="glass-card stat-card" style="border-color: var(--info);">
            <span class="label-muted">Compromissos Hoje</span>
            <div class="stat-value"><?= $e_hoje ?></div>
        </div>
    </div>

    <div class="glass-card">
        <div class="section-title"><i class="fas fa-pie-chart" style="color: var(--primary);"></i> Panorama de Processos</div>
        <div style="max-height: 350px;">
            <canvas id="chartProcessos"></canvas>
        </div>
    </div>
</div>

<script>
    const ctx = document.getElementById('chartProcessos').getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_column($processos_status, 'status')) ?>,
            datasets: [{
                data: <?= json_encode(array_column($processos_status, 'total')) ?>,
                backgroundColor: ['#7c3aed', '#06d6a0', '#f59e0b', '#ef4444', '#3b82f6', '#ff4d94'],
                borderWidth: 2,
                borderColor: '#1a1a2e'
            }]
        },
        options: {
            maintainAspectRatio: false,
            cutout: '70%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { color: '#e2e8f0', padding: 25, font: { size: 13, weight: '500' } }
                }
            }
        }
    });
</script>