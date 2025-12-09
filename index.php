<?php

require_once 'PHPSourceControl.php';

$config = [
    'github_token' => 'ghp_token',
    'github_owner' => 'username',
    'github_repo' => 'PHPSourceControl',
    'github_branch' => 'master',
    'project_path' => __DIR__,
    'excluded_files' => ['.git', '.env', 'vendor', 'node_modules', 'storage'],
    'auto_backup' => true
];

$sourceControl = new PHPSourceControl($config);

$action = $_GET['action'] ?? 'dashboard';

if ($action !== 'dashboard') {
    header('Content-Type: application/json');
    
    switch ($action) {
        case 'update':
            echo json_encode($sourceControl->update());
            break;
            
        case 'status':
            echo json_encode($sourceControl->getStatus());
            break;
            
        case 'logs':
            echo json_encode(['logs' => $sourceControl->getLogs()]);
            break;
            
        case 'backups':
            echo json_encode(['backups' => $sourceControl->getBackups()]);
            break;
            
        default:
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PHP Source Control</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .navbar-brand {
            font-weight: 600;
        }
        .card {
            border: none;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
            margin-bottom: 1.5rem;
        }
        .card-header {
            background-color: #fff;
            border-bottom: 2px solid #e9ecef;
            font-weight: 600;
        }
        .log-container {
            background-color: #212529;
            color: #f8f9fa;
            border-radius: 0.375rem;
            padding: 1rem;
            max-height: 400px;
            overflow-y: auto;
            font-family: 'Courier New', monospace;
            font-size: 0.875rem;
        }
        .log-line {
            padding: 0.25rem 0;
            border-bottom: 1px solid #343a40;
        }
        .log-line:last-child {
            border-bottom: none;
        }
        .log-line.success {
            color: #28a745;
        }
        .log-line.error {
            color: #dc3545;
        }
        .log-line.info {
            color: #17a2b8;
        }
        .backup-name {
            font-weight: 500;
            color: #212529;
        }
        .backup-meta {
            font-size: 0.875rem;
            color: #6c757d;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark bg-primary mb-4">
        <div class="container-fluid">
            <span class="navbar-brand mb-0 h1">PHP Source Control</span>
            <span class="navbar-text text-white">
                Automatic deployment from GitHub repository
            </span>
        </div>
    </nav>

    <div class="container">
        <div id="alert" class="alert alert-dismissible fade" role="alert" style="display: none;">
            <button type="button" class="btn-close" onclick="document.getElementById('alert').style.display='none'"></button>
            <div id="alert-content"></div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        Current Status
                    </div>
                    <div class="card-body" id="status-content">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        Latest Commit
                    </div>
                    <div class="card-body" id="commit-content">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        Backups
                    </div>
                    <div class="card-body" id="backups-content">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>System Logs</span>
                <div>
                    <button class="btn btn-primary btn-sm" id="updateBtn" onclick="updateNow()">
                        <span id="updateBtnText">Update Now</span>
                        <span class="spinner-border spinner-border-sm ms-2" id="spinner" style="display:none;"></span>
                    </button>
                    <button class="btn btn-secondary btn-sm ms-2" onclick="loadLogs()">
                        Refresh Logs
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="log-container" id="logs">
                    <div class="log-line info">Loading logs...</div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        function loadStatus() {
            fetch('?action=status')
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const status = data.github.connected ?
                            '<span class="badge bg-success">Connected</span>' :
                            '<span class="badge bg-danger">Disconnected</span>';

                        document.getElementById('status-content').innerHTML = `
                            <div>
                                <strong class="d-block mb-1">GitHub Status:</strong>
                                ${status}
                            </div>
                        `;

                        if (data.github.latest_commit) {
                            const commit = data.github.latest_commit;
                            document.getElementById('commit-content').innerHTML = `
                                <div class="mb-2">
                                    <strong class="d-block text-muted small">SHA</strong>
                                    <code class="small">${commit.sha}</code>
                                </div>
                                <div class="mb-2">
                                    <strong class="d-block text-muted small">Author</strong>
                                    <span>${commit.author}</span>
                                </div>
                                <div class="mb-2">
                                    <strong class="d-block text-muted small">Message</strong>
                                    <span>${commit.message}</span>
                                </div>
                                <div>
                                    <strong class="d-block text-muted small">Date</strong>
                                    <span class="small">${new Date(commit.date).toLocaleString()}</span>
                                </div>
                            `;
                        }
                    } else {
                        document.getElementById('status-content').innerHTML = `
                            <div class="alert alert-danger mb-0" role="alert">
                                ${data.error}
                            </div>
                        `;
                    }
                })
                .catch(err => {
                    document.getElementById('status-content').innerHTML = `
                        <div class="alert alert-danger mb-0" role="alert">
                            Failed to load status
                        </div>
                    `;
                });
        }

        function loadBackups() {
            fetch('?action=backups')
                .then(r => r.json())
                .then(data => {
                    if (data.backups && data.backups.length > 0) {
                        let html = `
                            <div class="mb-3">
                                <span class="badge bg-info text-dark">Total: ${data.backups.length}</span>
                            </div>
                            <div class="list-group list-group-flush">
                        `;
                        data.backups.slice(0, 3).forEach(backup => {
                            html += `
                                <div class="list-group-item px-0 border-0 border-bottom">
                                    <div class="backup-name">${backup.name}</div>
                                    <div class="backup-meta">${backup.size} • ${backup.date}</div>
                                </div>
                            `;
                        });
                        html += '</div>';
                        document.getElementById('backups-content').innerHTML = html;
                    } else {
                        document.getElementById('backups-content').innerHTML = `
                            <div class="alert alert-info mb-0" role="alert">
                                No backups found
                            </div>
                        `;
                    }
                })
                .catch(err => {
                    document.getElementById('backups-content').innerHTML = `
                        <div class="alert alert-danger mb-0" role="alert">
                            Failed to load backups
                        </div>
                    `;
                });
        }

        function loadLogs() {
            fetch('?action=logs')
                .then(r => r.json())
                .then(data => {
                    const logsDiv = document.getElementById('logs');
                    logsDiv.innerHTML = '';
                    
                    if (data.logs.length === 0) {
                        logsDiv.innerHTML = '<div class="log-line info">No logs available</div>';
                        return;
                    }
                    
                    data.logs.forEach(log => {
                        const div = document.createElement('div');
                        div.className = 'log-line';
                        
                        if (log.includes('SUCCESS')) div.classList.add('success');
                        else if (log.includes('ERROR')) div.classList.add('error');
                        else div.classList.add('info');
                        
                        div.textContent = log;
                        logsDiv.appendChild(div);
                    });
                    
                    logsDiv.scrollTop = logsDiv.scrollHeight;
                })
                .catch(err => {
                    document.getElementById('logs').innerHTML = '<div class="log-line error">Failed to load logs</div>';
                });
        }

        function showAlert(message, type) {
            const alert = document.getElementById('alert');
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';

            alert.className = `alert ${alertClass} alert-dismissible fade show`;
            document.getElementById('alert-content').innerHTML = message;
            alert.style.display = 'block';

            setTimeout(() => {
                alert.classList.remove('show');
                setTimeout(() => {
                    alert.style.display = 'none';
                }, 150);
            }, 5000);
        }

        function updateNow() {
            const btn = document.getElementById('updateBtn');
            const spinner = document.getElementById('spinner');
            
            btn.disabled = true;
            spinner.style.display = 'inline-block';
            
            fetch('?action=update')
                .then(r => r.json())
                .then(data => {
                    btn.disabled = false;
                    spinner.style.display = 'none';
                    
                    if (data.success) {
                        showAlert(`
                            <strong>Update Successful!</strong><br>
                            Commit: ${data.commit.sha} - ${data.commit.message}<br>
                            Files updated: ${data.files.length}
                            ${data.errors.length > 0 ? `<br>Errors: ${data.errors.length}` : ''}
                        `, 'success');
                    } else {
                        showAlert(`<strong>Update Failed!</strong><br>${data.error}`, 'error');
                    }

                    loadStatus();
                    loadBackups();
                    loadLogs();
                })
                .catch(err => {
                    btn.disabled = false;
                    spinner.style.display = 'none';
                    showAlert(`<strong>Error!</strong><br>${err.message}`, 'error');
                });
        }

        loadStatus();
        loadBackups();
        loadLogs();
        
        setInterval(loadStatus, 30000);
    </script>
</body>
</html>