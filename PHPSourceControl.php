<?php

class PHPSourceControl
{
    private $config = [];
    private $paths = [];
    
    public function __construct($config = [])
    {
        $this->config = array_merge([
            'github_token' => '',
            'github_owner' => '',
            'github_repo' => '',
            'github_branch' => 'main',
            'project_path' => __DIR__,
            'excluded_files' => ['.git', '.env', 'vendor', 'node_modules', 'storage'],
            'auto_backup' => true
        ], $config);

        $this->paths = [
            'base' => $this->config['project_path'],
            'storage' => $this->config['project_path'] . '/storage',
            'logs' => $this->config['project_path'] . '/storage/logs',
            'backups' => $this->config['project_path'] . '/storage/backups'
        ];

        $this->initDirectories();
    }
    
    private function initDirectories()
    {
        foreach ($this->paths as $key => $path) {
            if ($key !== 'base' && !is_dir($path)) {
                mkdir($path, 0755, true);
            }
        }
    }
    
    public function update()
    {
        try {
            $result = [
                'success' => true,
                'timestamp' => date('Y-m-d H:i:s'),
                'files' => [],
                'errors' => []
            ];
            
            if ($this->config['auto_backup']) {
                $this->createBackup();
            }
            
            $latestCommit = $this->getLatestCommit();
            $changedFiles = $this->getChangedFiles($latestCommit['sha']);
            
            foreach ($changedFiles as $file) {
                if ($this->isExcluded($file['filename'])) {
                    continue;
                }
                
                try {
                    if ($file['status'] === 'removed') {
                        $this->deleteFile($file['filename']);
                        $result['files'][] = [
                            'name' => $file['filename'],
                            'action' => 'deleted',
                            'status' => 'success'
                        ];
                    } else {
                        $content = $this->getFileContent($file['filename']);
                        $this->saveFile($file['filename'], $content);
                        $result['files'][] = [
                            'name' => $file['filename'],
                            'action' => $file['status'],
                            'status' => 'success'
                        ];
                    }
                } catch (\Exception $e) {
                    $result['errors'][] = [
                        'file' => $file['filename'],
                        'error' => $e->getMessage()
                    ];
                }
            }
            
            $result['commit'] = [
                'sha' => substr($latestCommit['sha'], 0, 7),
                'message' => $latestCommit['commit']['message'],
                'author' => $latestCommit['commit']['author']['name'],
                'date' => $latestCommit['commit']['author']['date']
            ];
            
            $this->clearCache();
            $this->log('SUCCESS: Updated ' . count($result['files']) . ' files - Commit: ' . $result['commit']['sha']);
            
        } catch (\Exception $e) {
            $result = [
                'success' => false,
                'error' => $e->getMessage(),
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
            $this->log('ERROR: ' . $e->getMessage());
        }

        $this->saveUpdateStatus($result);

        return $result;
    }
    
    public function getStatus()
    {
        try {
            $latestCommit = $this->getLatestCommit();
            $statusFile = $this->paths['storage'] . '/status.json';
            
            $status = [
                'success' => true,
                'github' => [
                    'connected' => true,
                    'latest_commit' => [
                        'sha' => substr($latestCommit['sha'], 0, 7),
                        'full_sha' => $latestCommit['sha'],
                        'message' => $latestCommit['commit']['message'],
                        'author' => $latestCommit['commit']['author']['name'],
                        'date' => $latestCommit['commit']['author']['date']
                    ]
                ],
                'local' => [
                    'last_update' => file_exists($statusFile) ? json_decode(file_get_contents($statusFile), true) : null
                ]
            ];

            return $status;
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    public function getLogs($limit = 50)
    {
        $logFile = $this->paths['logs'] . '/deployments.log';
        
        if (!file_exists($logFile)) {
            return [];
        }
        
        $logs = file($logFile, FILE_IGNORE_NEW_LINES);
        return array_reverse(array_slice($logs, -$limit));
    }
    
    public function getBackups()
    {
        $backups = [];
        $files = glob($this->paths['backups'] . '/*.zip');
        
        foreach ($files as $file) {
            $backups[] = [
                'name' => basename($file),
                'size' => $this->formatBytes(filesize($file)),
                'date' => date('Y-m-d H:i:s', filemtime($file)),
                'path' => $file
            ];
        }
        
        usort($backups, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
        
        return $backups;
    }
    
    private function getLatestCommit()
    {
        $url = "https://api.github.com/repos/{$this->config['github_owner']}/{$this->config['github_repo']}/commits/{$this->config['github_branch']}";
        return $this->githubRequest($url);
    }
    
    private function getChangedFiles($commitSha)
    {
        $url = "https://api.github.com/repos/{$this->config['github_owner']}/{$this->config['github_repo']}/commits/{$commitSha}";
        $commit = $this->githubRequest($url);
        return $commit['files'] ?? [];
    }
    
    private function getFileContent($filename)
    {
        $url = "https://api.github.com/repos/{$this->config['github_owner']}/{$this->config['github_repo']}/contents/{$filename}?ref={$this->config['github_branch']}";
        $response = $this->githubRequest($url);
        
        if (isset($response['content'])) {
            return base64_decode($response['content']);
        }
        
        throw new \Exception("Cannot get content for: {$filename}");
    }
    
    private function saveFile($filename, $content)
    {
        $fullPath = $this->paths['base'] . '/' . $filename;
        $dir = dirname($fullPath);
        
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        file_put_contents($fullPath, $content);
    }
    
    private function deleteFile($filename)
    {
        $fullPath = $this->paths['base'] . '/' . $filename;
        
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }
    }
    
    private function isExcluded($filename)
    {
        foreach ($this->config['excluded_files'] as $excluded) {
            if (strpos($filename, $excluded) === 0) {
                return true;
            }
        }
        return false;
    }
    
    private function githubRequest($url)
    {
        $ch = curl_init();
        
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: token ' . $this->config['github_token'],
                'User-Agent: PHPSourceControl',
                'Accept: application/vnd.github.v3+json'
            ],
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new \Exception("cURL error: {$error}");
        }
        
        if ($httpCode !== 200) {
            throw new \Exception("GitHub API error: HTTP {$httpCode}");
        }
        
        return json_decode($response, true);
    }
    
    private function createBackup()
    {
        $backupFile = $this->paths['backups'] . '/backup_' . date('Y-m-d_H-i-s') . '.zip';
        $zip = new ZipArchive();
        
        if ($zip->open($backupFile, ZipArchive::CREATE) !== true) {
            throw new \Exception('Cannot create backup file');
        }
        
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->paths['base']),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isDir() && !$this->isExcluded($file->getPathname())) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($this->paths['base']) + 1);
                $zip->addFile($filePath, $relativePath);
            }
        }
        
        $zip->close();
        $this->log('INFO: Backup created - ' . basename($backupFile));
        
        $this->cleanOldBackups();
    }
    
    private function cleanOldBackups($keepLast = 5)
    {
        $backups = glob($this->paths['backups'] . '/*.zip');
        
        if (count($backups) <= $keepLast) {
            return;
        }
        
        usort($backups, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        
        foreach (array_slice($backups, $keepLast) as $oldBackup) {
            unlink($oldBackup);
        }
    }
    
    private function clearCache()
    {
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }

        if (function_exists('apcu_clear_cache')) {
            apcu_clear_cache();
        }
    }

    private function saveUpdateStatus($result)
    {
        file_put_contents(
            $this->paths['storage'] . '/status.json',
            json_encode($result, JSON_PRETTY_PRINT)
        );
    }
    
    private function log($message)
    {
        $logFile = $this->paths['logs'] . '/deployments.log';
        $timestamp = date('Y-m-d H:i:s');
        file_put_contents($logFile, "[{$timestamp}] {$message}\n", FILE_APPEND);
    }
    
    private function formatBytes($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}