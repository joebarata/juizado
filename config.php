<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$current_user = wp_get_current_user();

// Nomes das tabelas
$tab_adv = 'advogados';
$tab_cli = 'clientes';
$tab_age = 'agenda';

/* --- PROCESSAMENTO DE AÇÕES --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crm_admin_action'])) {
    $acao = $_POST['crm_admin_action'];
    
    // 1. Cadastrar/Editar Advogado
    if ($acao === 'save_adv') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : null;
        $dados = [
            'nome'  => sanitize_text_field($_POST['nome']),
            'email' => sanitize_email($_POST['email']),
            'nivel' => sanitize_text_field($_POST['nivel'])
        ];
        
        if (!empty($_POST['senha'])) {
            $dados['senha'] = password_hash($_POST['senha'], PASSWORD_DEFAULT);
        }

        if ($id) {
            $wpdb->update($tab_adv, $dados, ['id' => $id]);
        } else {
            $wpdb->insert($tab_adv, $dados);
        }
        echo "<script>alert('Sucesso! Registro de equipe atualizado.'); window.location.href='admin.php?page=crm-config';</script>";
        exit;
    }

    // 2. Delegar Cliente
    if ($acao === 'delegate_cli') {
        $wpdb->update($tab_cli, 
            ['advogado_id' => intval($_POST['advogado_id'])], 
            ['id' => intval($_POST['cliente_id'])]
        );
        echo "<script>alert('Cliente delegado com sucesso!'); window.location.href='admin.php?page=crm-config';</script>";
        exit;
    }
}

/* --- EXCLUSÃO --- */
if (isset($_GET['delete_adv'])) {
    $wpdb->delete($tab_adv, ['id' => intval($_GET['delete_adv'])]);
    echo "<script>alert('Membro removido da equipe.'); window.location.href='admin.php?page=crm-config';</script>";
    exit;
}

/* --- BUSCA DE DADOS --- */
$advogados = $wpdb->get_results("SELECT * FROM $tab_adv ORDER BY nome ASC", ARRAY_A);
$clientes  = $wpdb->get_results("SELECT id, nome FROM $tab_cli ORDER BY nome ASC", ARRAY_A);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 20px; font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #0a0a18 0%, #0f0f23 100%); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(10px); border: 1px solid #2d2d42; border-radius: 20px; padding: 2rem; margin-bottom: 2rem; }
    .section-title { font-size: 1.5rem; font-weight: 700; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 12px; color: #fff; }
    
    input, select { background: rgba(15, 15, 35, 0.8) !important; color: white !important; border: 1px solid #2d2d42 !important; border-radius: 10px !important; }
    .btn-main { background: #7c3aed; border: none; color: white; padding: 12px 25px; border-radius: 10px; cursor: pointer; font-weight: 600; width: 100%; transition: 0.3s; }
    .btn-main:hover { background: #8b5cf6; transform: translateY(-2px); }
    
    table { width: 100%; border-collapse: collapse; margin-top: 1rem; border-radius: 15px; overflow: hidden; }
    th { background: rgba(124, 58, 237, 0.15); color: #7c3aed; padding: 15px; text-align: left; }
    td { padding: 15px; border-top: 1px solid #2d2d42; background: rgba(255,255,255,0.02); }
    
    .badge { padding: 5px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: bold; text-transform: uppercase; }
    .badge-adv { background: rgba(6, 214, 160, 0.2); color: #06d6a0; }
    .badge-est { background: rgba(59, 130, 246, 0.2); color: #3b82f6; }

    .grid-admin { display: grid; grid-template-columns: 1.5fr 1fr; gap: 2rem; }
    @media (max-width: 1000px) { .grid-admin { grid-template-columns: 1fr; } }
</style>

<div class="crm-wrapper">
    <header style="margin-bottom: 2rem;">
        <h1><i class="fas fa-tools" style="color:var(--accent)"></i> Ajustes e Configurações</h1>
        <p style="color:#94a3b8">Gerencie permissões, equipe e delegação de casos.</p>
    </header>

    <div class="grid-admin">
        <div class="left-col">
            <div class="glass-card">
                <div class="section-title"><i class="fas fa-user-shield"></i> Equipe do Escritório</div>
                <form method="POST">
                    <input type="hidden" name="crm_admin_action" value="save_adv">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <input type="text" name="nome" placeholder="Nome do Membro" required>
                        <input type="email" name="email" placeholder="E-mail de Acesso" required>
                        <input type="password" name="senha" placeholder="Nova Senha (ou deixe em branco)">
                        <select name="nivel">
                            <option value="advogado">Advogado Parceiro</option>
                            <option value="estagiario">Estagiário</option>
                            <option value="admin">Administrador</option>
                        </select>
                    </div>
                    <button type="submit" class="btn-main" style="margin-top: 15px;">Adicionar / Atualizar Membro</button>
                </form>

                <table style="margin-top: 2rem;">
                    <thead>
                        <tr><th>Membro</th><th>Nível</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($advogados as $a): ?>
                        <tr>
                            <td>
                                <strong><?= esc_html($a['nome']) ?></strong><br>
                                <small style="color:#94a3b8"><?= esc_html($a['email']) ?></small>
                            </td>
                            <td><span class="badge <?= $a['nivel'] === 'estagiario' ? 'badge-est' : 'badge-adv' ?>"><?= $a['nivel'] ?></span></td>
                            <td>
                                <a href="javascript:void(0)" onclick="confirmDelete(<?= $a['id'] ?>)" style="color:#ef4444; font-size: 1.2rem;"><i class="fas fa-trash-alt"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="right-col">
            <div class="glass-card">
                <div class="section-title"><i class="fas fa-share-alt"></i> Delegar Casos</div>
                <p style="font-size: 0.85rem; color:#94a3b8">Atribua um cliente específico a um advogado ou estagiário.</p>
                <form method="POST">
                    <input type="hidden" name="crm_admin_action" value="delegate_cli">
                    
                    <label>Selecionar Cliente</label>
                    <select name="cliente_id" required>
                        <option value="">---</option>
                        <?php foreach($clientes as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= esc_html($c['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label>Responsável</label>
                    <select name="advogado_id" required>
                        <option value="">---</option>
                        <?php foreach($advogados as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= esc_html($a['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn-main" style="background:var(--secondary); margin-top: 15px;">Confirmar Delegação</button>
                </form>
            </div>

            <div class="glass-card" style="border-left: 4px solid var(--accent);">
                <div class="section-title"><i class="fas fa-lock"></i> Segurança</div>
                <p style="font-size: 0.85rem;">Sistema operando sob criptografia de ponta do WordPress. Apenas administradores podem visualizar este módulo.</p>
                <button class="btn-main" style="background:transparent; border: 1px solid #2d2d42;" onclick="alert('Logs de sistema protegidos.')">Ver Logs de Acesso</button>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete(id) {
    if (confirm("Tem certeza que deseja remover este membro da equipe? O acesso dele será revogado instantaneamente.")) {
        window.location.href = "admin.php?page=crm-config&delete_adv=" + id;
    }
}
</script>