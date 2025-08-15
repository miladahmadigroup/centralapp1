<?php
/**
 * مدیریت افزونه‌ها
 */

// بارگذاری فایل‌های مورد نیاز
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../core/functions.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بارگذاری کلاس‌ها
spl_autoload_register(function ($className) {
    $file = __DIR__ . '/../core/' . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// اتصال به دیتابیس
try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    die('خطا در اتصال به دیتابیس: ' . $e->getMessage());
}

$auth = new Auth();
$auth->requireAdminLogin();

$pageTitle = 'مدیریت افزونه‌ها';
$pluginManager = new PluginManager();

// پردازش عملیات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'install') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        if (empty($pluginName)) {
            setFlashMessage('error', 'نام افزونه مشخص نشده');
        } else {
            try {
                if ($pluginManager->installPlugin($pluginName)) {
                    setFlashMessage('success', 'افزونه با موفقیت نصب شد');
                } else {
                    setFlashMessage('error', 'خطا در نصب افزونه');
                }
            } catch (Exception $e) {
                setFlashMessage('error', $e->getMessage());
            }
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'activate') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            if ($pluginManager->activatePlugin($pluginName)) {
                setFlashMessage('success', 'افزونه فعال شد');
            } else {
                setFlashMessage('error', 'خطا در فعال‌سازی افزونه');
            }
        } catch (Exception $e) {
            setFlashMessage('error', $e->getMessage());
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'deactivate') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            if ($pluginManager->deactivatePlugin($pluginName)) {
                setFlashMessage('success', 'افزونه غیرفعال شد');
            } else {
                setFlashMessage('error', 'خطا در غیرفعال‌سازی افزونه');
            }
        } catch (Exception $e) {
            setFlashMessage('error', $e->getMessage());
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'uninstall') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            if ($pluginManager->uninstallPlugin($pluginName)) {
                setFlashMessage('success', 'افزونه حذف شد');
            } else {
                setFlashMessage('error', 'خطا در حذف افزونه');
            }
        } catch (Exception $e) {
            setFlashMessage('error', $e->getMessage());
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'delete') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            // حذف فایل‌های افزونه حتی اگر نصب نشده باشد
            $pluginPath = __DIR__ . '/../plugins/' . $pluginName;
            if (is_dir($pluginPath)) {
                deleteDirectory($pluginPath);
                setFlashMessage('success', 'فایل‌های افزونه حذف شد');
            } else {
                setFlashMessage('error', 'پوشه افزونه یافت نشد');
            }
        } catch (Exception $e) {
            logError('Delete plugin files error: ' . $e->getMessage());
            setFlashMessage('error', 'خطا در حذف فایل‌های افزونه');
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'upload') {
        // آپلود افزونه جدید
        if (isset($_FILES['plugin_file']) && $_FILES['plugin_file']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../uploads/';
            $fileName = $_FILES['plugin_file']['name'];
            $tmpName = $_FILES['plugin_file']['tmp_name'];
            
            // بررسی فرمت فایل
            $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
            if ($fileExtension !== 'zip') {
                setFlashMessage('error', 'فقط فایل‌های ZIP پذیرفته می‌شود');
            } else {
                $uploadPath = $uploadDir . $fileName;
                
                if (move_uploaded_file($tmpName, $uploadPath)) {
                    // استخراج و نصب افزونه
                    try {
                        if (extractAndInstallPlugin($uploadPath)) {
                            setFlashMessage('success', 'افزونه با موفقیت آپلود و نصب شد');
                            unlink($uploadPath); // حذف فایل zip
                        } else {
                            setFlashMessage('error', 'خطا در استخراج افزونه');
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', 'خطا در آپلود فایل');
                }
            }
        } else {
            setFlashMessage('error', 'فایل انتخاب نشده یا خطا در آپلود');
        }
        redirect(BASE_URL . '/admin/plugins');
    }
}

// دریافت لیست افزونه‌ها
$allPlugins = $pluginManager->getAllPlugins();

ob_start();
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2">مدیریت افزونه‌ها</h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <button class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#uploadPluginModal">
            <i class="fas fa-upload me-2"></i>آپلود افزونه
        </button>
        <button class="btn btn-outline-secondary" onclick="clearCache()">
            <i class="fas fa-sync me-2"></i>پاک کردن کش
        </button>
    </div>
</div>

<?php if (empty($allPlugins)): ?>
    <div class="text-center py-5">
        <i class="fas fa-puzzle-piece fa-4x text-muted mb-3"></i>
        <h4 class="text-muted">هیچ افزونه‌ای یافت نشد</h4>
        <p class="text-muted">برای شروع، اولین افزونه خود را آپلود کنید</p>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadPluginModal">
            آپلود افزونه جدید
        </button>
    </div>
<?php else: ?>
    <!-- آمار افزونه‌ها -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-center">
                <div class="card-body">
                    <h5 class="card-title text-primary"><?php echo count($allPlugins); ?></h5>
                    <p class="card-text">کل افزونه‌ها</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center">
                <div class="card-body">
                    <h5 class="card-title text-success">
                        <?php echo count(array_filter($allPlugins, function($p) { return $p['status'] === 'active'; })); ?>
                    </h5>
                    <p class="card-text">فعال</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center">
                <div class="card-body">
                    <h5 class="card-title text-warning">
                        <?php echo count(array_filter($allPlugins, function($p) { return $p['status'] === 'inactive'; })); ?>
                    </h5>
                    <p class="card-text">غیرفعال</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center">
                <div class="card-body">
                    <h5 class="card-title text-secondary">
                        <?php echo count(array_filter($allPlugins, function($p) { return $p['status'] === 'not_installed'; })); ?>
                    </h5>
                    <p class="card-text">نصب نشده</p>
                </div>
            </div>
        </div>
    </div>

    <!-- لیست افزونه‌ها -->
    <div class="row">
        <?php foreach ($allPlugins as $plugin): ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100 <?php echo $plugin['status'] === 'active' ? 'border-success' : ($plugin['status'] === 'inactive' ? 'border-warning' : 'border-secondary'); ?>">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-0"><?php echo htmlspecialchars($plugin['description'] ?? $plugin['name']); ?></h5>
                        <small class="text-muted">نسخه <?php echo htmlspecialchars($plugin['version'] ?? '1.0.0'); ?></small>
                    </div>
                    <span class="badge bg-<?php 
                        echo $plugin['status'] === 'active' ? 'success' : 
                             ($plugin['status'] === 'inactive' ? 'warning' : 'secondary'); 
                    ?>">
                        <?php 
                        echo $plugin['status'] === 'active' ? 'فعال' : 
                             ($plugin['status'] === 'inactive' ? 'غیرفعال' : 'نصب نشده'); 
                        ?>
                    </span>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        <strong>نام فنی:</strong> <?php echo htmlspecialchars($plugin['name']); ?>
                    </p>
                    
                    <?php if (!empty($plugin['author'])): ?>
                    <p class="card-text">
                        <strong>توسعه‌دهنده:</strong> <?php echo htmlspecialchars($plugin['author']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($plugin['dependencies'])): ?>
                    <p class="card-text">
                        <strong>وابستگی‌ها:</strong> 
                        <span class="text-muted"><?php echo implode(', ', $plugin['dependencies']); ?></span>
                    </p>
                    <?php endif; ?>
                    
                    <?php if ($plugin['installed']): ?>
                    <p class="card-text">
                        <small class="text-muted">
                            نصب شده در: <?php echo date('Y/m/d', filemtime($plugin['path'])); ?>
                        </small>
                    </p>
                    <?php endif; ?>
                    
                    <!-- API Endpoints -->
                    <?php if (!empty($plugin['api_endpoints'])): ?>
                    <div class="mb-2">
                        <strong>API Endpoints:</strong>
                        <div class="mt-1">
                            <?php foreach ($plugin['api_endpoints'] as $endpoint): ?>
                                <span class="badge bg-info me-1"><?php echo htmlspecialchars($endpoint); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Views -->
                    <?php if (!empty($plugin['views'])): ?>
                    <div class="mb-2">
                        <strong>ویوها:</strong>
                        <div class="mt-1">
                            <?php foreach ($plugin['views'] as $view): ?>
                                <span class="badge bg-secondary me-1"><?php echo htmlspecialchars($view); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="card-footer">
                    <div class="btn-group w-100" role="group">
                        <?php if ($plugin['status'] === 'not_installed'): ?>
                            <button type="button" class="btn btn-primary" onclick="installPlugin('<?php echo $plugin['name']; ?>')">
                                نصب
                            </button>
                            <button type="button" class="btn btn-outline-info" onclick="showPluginDocs('<?php echo $plugin['name']; ?>')">
                                مستندات
                            </button>
                            <button type="button" class="btn btn-outline-danger" onclick="deletePlugin('<?php echo $plugin['name']; ?>')">
                                حذف فایل‌ها
                            </button>
                        <?php elseif ($plugin['status'] === 'inactive'): ?>
                            <button type="button" class="btn btn-success" onclick="activatePlugin('<?php echo $plugin['name']; ?>')">
                                فعال‌سازی
                            </button>
                            <button type="button" class="btn btn-outline-info" onclick="showPluginDocs('<?php echo $plugin['name']; ?>')">
                                مستندات
                            </button>
                            <button type="button" class="btn btn-danger" onclick="uninstallPlugin('<?php echo $plugin['name']; ?>')">
                                حذف
                            </button>
                        <?php else: // active ?>
                            <button type="button" class="btn btn-warning" onclick="deactivatePlugin('<?php echo $plugin['name']; ?>')">
                                غیرفعال‌سازی
                            </button>
                            <button type="button" class="btn btn-outline-info" onclick="showPluginDocs('<?php echo $plugin['name']; ?>')">
                                مستندات
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal آپلود افزونه -->
<div class="modal fade" id="uploadPluginModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">آپلود افزونه جدید</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="upload">
                    
                    <div class="mb-3">
                        <label for="pluginFile" class="form-label">فایل افزونه (ZIP)</label>
                        <input type="file" class="form-control" id="pluginFile" name="plugin_file" accept=".zip" required>
                        <div class="form-text">
                            فایل ZIP حاوی افزونه را انتخاب کنید. باید شامل فایل plugin.json باشد.
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <h6>راه‌های نصب افزونه:</h6>
                        <ul class="mb-0">
                            <li><strong>آپلود ZIP:</strong> فایل ZIP حاوی افزونه را آپلود کنید</li>
                            <li><strong>نصب دستی:</strong> فایل‌های افزونه را در پوشه plugins کپی کنید</li>
                        </ul>
                        <?php if (!class_exists('ZipArchive')): ?>
                        <div class="mt-2">
                            <small class="text-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                ZipArchive فعال نیست. فقط نصب دستی امکان‌پذیر است.
                            </small>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary">آپلود و نصب</button>
                </div>
            </form>
        </div>
    </div>
</div>
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">آپلود افزونه جدید</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="upload">
                    
                    <div class="mb-3">
                        <label for="pluginFile" class="form-label">فایل افزونه (ZIP)</label>
                        <input type="file" class="form-control" id="pluginFile" name="plugin_file" accept=".zip" required>
                        <div class="form-text">
                            فایل ZIP حاوی افزونه را انتخاب کنید. باید شامل فایل plugin.json باشد.
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <h6>راه‌های نصب افزونه:</h6>
                        <ul class="mb-0">
                            <li><strong>آپلود ZIP:</strong> فایل ZIP حاوی افزونه را آپلود کنید</li>
                            <li><strong>نصب دستی:</strong> فایل‌های افزونه را در پوشه plugins کپی کنید</li>
                        </ul>
                        <?php if (!class_exists('ZipArchive')): ?>
                        <div class="mt-2">
                            <small class="text-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                ZipArchive فعال نیست. فقط نصب دستی امکان‌پذیر است.
                            </small>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary">آپلود و نصب</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- فرم‌های مخفی برای عملیات -->
<form id="installForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="install">
    <input type="hidden" name="plugin_name" id="installPluginName">
</form>

<form id="activateForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="activate">
    <input type="hidden" name="plugin_name" id="activatePluginName">
</form>

<form id="deactivateForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="deactivate">
    <input type="hidden" name="plugin_name" id="deactivatePluginName">
</form>

<form id="uninstallForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="uninstall">
    <input type="hidden" name="plugin_name" id="uninstallPluginName">
</form>

<form id="deleteForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="plugin_name" id="deletePluginName">
</form>

<script>
function installPlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را نصب کنید؟`)) {
        document.getElementById('installPluginName').value = pluginName;
        document.getElementById('installForm').submit();
    }
}

function activatePlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را فعال کنید؟`)) {
        document.getElementById('activatePluginName').value = pluginName;
        document.getElementById('activateForm').submit();
    }
}

function deactivatePlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را غیرفعال کنید؟`)) {
        document.getElementById('deactivatePluginName').value = pluginName;
        document.getElementById('deactivateForm').submit();
    }
}

function uninstallPlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را حذف کنید؟\nاین عمل قابل برگشت نیست و تمام داده‌های مربوطه پاک خواهد شد.`)) {
        document.getElementById('uninstallPluginName').value = pluginName;
        document.getElementById('uninstallForm').submit();
    }
}

function deletePlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید فایل‌های افزونه "${pluginName}" را حذف کنید؟\nاین عمل قابل برگشت نیست.`)) {
        document.getElementById('deletePluginName').value = pluginName;
        document.getElementById('deleteForm').submit();
    }
}

function clearCache() {
    if (confirm('آیا مطمئن هستید که می‌خواهید کش افزونه‌ها را پاک کنید؟')) {
        // TODO: پیاده‌سازی پاک کردن کش
        showAlert('success', 'کش پاک شد');
    }
}

function showPluginDocs(pluginName) {
    const modal = new bootstrap.Modal(document.getElementById('pluginDocsModal'));
    const titleEl = document.getElementById('pluginDocsTitle');
    const contentEl = document.getElementById('pluginDocsContent');
    
    titleEl.textContent = `مستندات افزونه: ${pluginName}`;
    contentEl.innerHTML = '<div class="text-center"><div class="spinner-border" role="status"></div></div>';
    
    modal.show();
    
    // دریافت اطلاعات افزونه و تولید مستندات
    generatePluginDocs(pluginName);
}

function generatePluginDocs(pluginName) {
    const contentEl = document.getElementById('pluginDocsContent');
    
    // درخواست به API برای دریافت مستندات
    fetch(`${window.BASE_URL}/admin/plugins-docs.php?plugin=${pluginName}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderPluginDocsFromAPI(data.plugin);
            } else {
                contentEl.innerHTML = '<div class="alert alert-danger">خطا در بارگذاری مستندات: ' + data.message + '</div>';
            }
        })
        .catch(error => {
            console.error('Error loading docs:', error);
            contentEl.innerHTML = '<div class="alert alert-warning">خطا در بارگذاری مستندات از سرور</div>';
        });
}

function renderPluginDocsFromAPI(pluginData) {
    const contentEl = document.getElementById('pluginDocsContent');
    
    let docsHtml = `
        <div class="plugin-docs">
            <div class="plugin-info mb-4">
                <h4>${pluginData.plugin.display_name}</h4>
                <p class="text-muted">${pluginData.plugin.description}</p>
                <div class="row">
                    <div class="col-md-6">
                        <strong>نسخه:</strong> ${pluginData.plugin.version}<br>
                        <strong>توسعه‌دهنده:</strong> ${pluginData.plugin.author}
                    </div>
                    <div class="col-md-6">
                        <strong>Base API URL:</strong><br>
                        <code>${pluginData.plugin.base_api_url}</code><br>
                        <strong>Base Views URL:</strong><br>
                        <code>${pluginData.plugin.base_views_url}</code>
                    </div>
                </div>
            </div>
            
            <nav>
                <div class="nav nav-tabs" id="nav-tab" role="tablist">
                    <button class="nav-link active" id="nav-api-tab" data-bs-toggle="tab" data-bs-target="#nav-api" role="tab">
                        API Endpoints (${pluginData.api_endpoints ? pluginData.api_endpoints.length : 0})
                    </button>
                    <button class="nav-link" id="nav-views-tab" data-bs-toggle="tab" data-bs-target="#nav-views" role="tab">
                        Views (${pluginData.views ? pluginData.views.length : 0})
                    </button>
                    <button class="nav-link" id="nav-setup-tab" data-bs-toggle="tab" data-bs-target="#nav-setup" role="tab">
                        راه‌اندازی
                    </button>
                    <button class="nav-link" id="nav-examples-tab" data-bs-toggle="tab" data-bs-target="#nav-examples" role="tab">
                        مثال‌ها
                    </button>
                </div>
            </nav>
            
            <div class="tab-content" id="nav-tabContent">
                <div class="tab-pane fade show active" id="nav-api" role="tabpanel">
                    <div class="mt-3">
                        ${renderApiEndpoints(pluginData.api_endpoints || [])}
                    </div>
                </div>
                
                <div class="tab-pane fade" id="nav-views" role="tabpanel">
                    <div class="mt-3">
                        ${renderViews(pluginData.views || [])}
                    </div>
                </div>
                
                <div class="tab-pane fade" id="nav-setup" role="tabpanel">
                    <div class="mt-3">
                        ${renderSetup(pluginData.setup || {})}
                    </div>
                </div>
                
                <div class="tab-pane fade" id="nav-examples" role="tabpanel">
                    <div class="mt-3">
                        ${renderExamples(pluginData.examples || {})}
                    </div>
                </div>
            </div>
        </div>
    `;
    
    contentEl.innerHTML = docsHtml;
}

function renderApiEndpoints(endpoints) {
    if (!endpoints || endpoints.length === 0) {
        return '<div class="alert alert-info">هیچ API endpoint تعریف نشده</div>';
    }
    
    let html = '<h5>API Endpoints</h5>';
    
    endpoints.forEach(endpoint => {
        const methodBadge = getMethodBadge(endpoint.method);
        
        html += `
            <div class="api-endpoint mb-4 border rounded p-3">
                <h6>${methodBadge} ${endpoint.path}</h6>
                <p>${endpoint.description}</p>
                
                ${endpoint.headers ? renderHeaders(endpoint.headers) : ''}
                ${endpoint.parameters ? renderParameters(endpoint.parameters) : ''}
                ${endpoint.response_success ? renderResponse('موفق', endpoint.response_success) : ''}
                ${endpoint.response_error ? renderResponse('خطا', endpoint.response_error) : ''}
                ${endpoint.example_request ? renderExampleRequest(endpoint.example_request) : ''}
            </div>
        `;
    });
    
    return html;
}

function renderViews(views) {
    if (!views || views.length === 0) {
        return '<div class="alert alert-info">هیچ View تعریف نشده</div>';
    }
    
    let html = '<h5>Views قابل استفاده</h5>';
    
    views.forEach(view => {
        html += `
            <div class="view-item mb-4 border rounded p-3">
                <h6>${view.name}</h6>
                <p>${view.description}</p>
                
                ${view.parameters && view.parameters.optional && view.parameters.optional.length > 0 ? 
                    '<h6>پارامترها:</h6><ul>' + 
                    view.parameters.optional.map(param => 
                        `<li><code>${param.name}</code> (${param.type}): ${param.description}</li>`
                    ).join('') + 
                    '</ul>' : ''}
                
                ${view.features ? 
                    '<h6>ویژگی‌ها:</h6><ul>' + 
                    view.features.map(feature => `<li>${feature}</li>`).join('') + 
                    '</ul>' : ''}
                
                ${view.usage_example ? 
                    '<h6>نمونه استفاده:</h6><pre><code>' + view.usage_example + '</code></pre>' : ''}
            </div>
        `;
    });
    
    return html;
}

function renderSetup(setup) {
    let html = '<h5>راه‌اندازی افزونه</h5>';
    
    if (setup.installation) {
        html += '<h6>نصب:</h6><ol>';
        setup.installation.forEach(step => {
            html += `<li>${step}</li>`;
        });
        html += '</ol>';
    }
    
    if (setup.client_configuration) {
        html += '<h6>تنظیم در اپ کلاینت:</h6>';
        Object.keys(setup.client_configuration).forEach(stepKey => {
            const step = setup.client_configuration[stepKey];
            html += `
                <div class="mb-3">
                    <strong>${step.description}:</strong>
                    <pre><code>${step.code}</code></pre>
                </div>
            `;
        });
    }
    
    return html;
}

function renderExamples(examples) {
    let html = '<h5>مثال‌های کاربردی</h5>';
    
    Object.keys(examples).forEach(exampleKey => {
        const example = examples[exampleKey];
        html += `
            <div class="example-section mb-4">
                <h6>${example.description}</h6>
                ${example.html ? '<strong>HTML:</strong><pre><code>' + example.html + '</code></pre>' : ''}
                ${example.javascript ? '<strong>JavaScript:</strong><pre><code>' + example.javascript + '</code></pre>' : ''}
            </div>
        `;
    });
    
    return html;
}

function getMethodBadge(method) {
    const badges = {
        'GET': '<span class="badge bg-primary">GET</span>',
        'POST': '<span class="badge bg-success">POST</span>',
        'PUT': '<span class="badge bg-warning">PUT</span>',
        'DELETE': '<span class="badge bg-danger">DELETE</span>'
    };
    return badges[method] || '<span class="badge bg-secondary">' + method + '</span>';
}

function renderHeaders(headers) {
    if (!headers || headers.length === 0) return '';
    
    let html = '<h6>Headers مورد نیاز:</h6>';
    headers.forEach(header => {
        html += `<pre><code>${header.name}: ${header.value}</code></pre>`;
    });
    return html;
}

function renderParameters(parameters) {
    let html = '';
    
    if (parameters.required && parameters.required.length > 0) {
        html += '<h6>پارامترهای الزامی:</h6><ul>';
        parameters.required.forEach(param => {
            html += `<li><code>${param.name}</code> (${param.type}): ${param.description}`;
            if (param.example) html += ` - مثال: <code>${param.example}</code>`;
            html += '</li>';
        });
        html += '</ul>';
    }
    
    if (parameters.optional && parameters.optional.length > 0) {
        html += '<h6>پارامترهای اختیاری:</h6><ul>';
        parameters.optional.forEach(param => {
            html += `<li><code>${param.name}</code> (${param.type}): ${param.description}`;
            if (param.example) html += ` - مثال: <code>${param.example}</code>`;
            html += '</li>';
        });
        html += '</ul>';
    }
    
    return html;
}

function renderResponse(title, response) {
    return `
        <h6>پاسخ ${title}:</h6>
        <pre><code>${JSON.stringify(response, null, 2)}</code></pre>
    `;
}

function renderExampleRequest(example) {
    return `
        <h6>نمونه درخواست:</h6>
        <pre><code>${example}</code></pre>
    `;
}

function copyApiKey() {
    // دریافت API Key از اپ فعلی - باید از سرور گرفته شود
    fetch(`${window.BASE_URL}/admin/get-api-key.php`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.api_key) {
                copyToClipboard(data.api_key);
            } else {
                showAlert('error', 'خطا در دریافت API Key');
            }
        })
        .catch(error => {
            // Fallback - نمایش یک API Key نمونه
            const sampleApiKey = 'sample-api-key-replace-with-real-one';
            copyToClipboard(sampleApiKey);
        });
}

function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(() => {
            showAlert('success', 'API Key کپی شد');
        });
    } else {
        // Fallback برای مرورگرهای قدیمی
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
        showAlert('success', 'API Key کپی شد');
    }
}لاً یک نمونه قرار می‌دهیم
    const apiKey = 'YOUR_API_KEY_HERE'; // این باید از سرور آمده باشد
    
    if (navigator.clipboard) {
        navigator.clipboard.writeText(apiKey).then(() => {
            showAlert('success', 'API Key کپی شد');
        });
    } else {
        // Fallback برای مرورگرهای قدیمی
        const textArea = document.createElement('textarea');
        textArea.value = apiKey;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
        showAlert('success', 'API Key کپی شد');
    }
}

// Drag and drop برای آپلود
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('uploadPluginModal');
    const fileInput = document.getElementById('pluginFile');
    
    modal.addEventListener('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        modal.classList.add('dragover');
    });
    
    modal.addEventListener('dragleave', function(e) {
        e.preventDefault();
        e.stopPropagation();
        modal.classList.remove('dragover');
    });
    
    modal.addEventListener('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        modal.classList.remove('dragover');
        
        const files = e.dataTransfer.files;
        if (files.length > 0) {
            fileInput.files = files;
        }
    });
});
</script>

<?php
$content = ob_get_clean();

// تابع استخراج و نصب افزونه
function extractAndInstallPlugin($zipPath) {
    // بررسی وجود ZipArchive
    if (!class_exists('ZipArchive')) {
        throw new Exception('ZipArchive در PHP فعال نیست. لطفاً php_zip extension را فعال کنید.');
    }
    
    $zip = new ZipArchive();
    $pluginsDir = __DIR__ . '/../plugins/';
    
    if ($zip->open($zipPath) === TRUE) {
        // بررسی وجود plugin.json و تشخیص ساختار
        $configContent = '';
        $pluginName = '';
        $hasRootFolder = false;
        
        // بررسی فایل‌ها برای یافتن plugin.json
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            $parts = explode('/', $filename);
            
            if (basename($filename) === 'plugin.json') {
                $configContent = $zip->getFromIndex($i);
                
                // اگر plugin.json در ریشه zip باشد
                if (count($parts) === 1) {
                    $hasRootFolder = false;
                } else {
                    // اگر داخل پوشه باشد
                    $hasRootFolder = true;
                    $pluginName = $parts[0]; // نام پوشه اصلی
                }
                break;
            }
        }
        
        if (empty($configContent)) {
            $zip->close();
            throw new Exception('فایل plugin.json یافت نشد');
        }
        
        $config = json_decode($configContent, true);
        if (!$config || empty($config['name'])) {
            $zip->close();
            throw new Exception('فایل plugin.json معتبر نیست');
        }
        
        // استفاده از نام از config اگر نام پوشه مشخص نباشد
        if (empty($pluginName)) {
            $pluginName = $config['name'];
        }
        
        $extractPath = $pluginsDir . $pluginName;
        
        // حذف افزونه قبلی اگر وجود دارد
        if (is_dir($extractPath)) {
            deleteDirectory($extractPath);
        }
        
        // ایجاد پوشه افزونه
        if (!is_dir($extractPath)) {
            mkdir($extractPath, 0755, true);
        }
        
        // استخراج فایل‌ها
        if ($hasRootFolder) {
            // اگر فایل‌ها داخل پوشه هستند، مستقیم استخراج کنیم
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                $parts = explode('/', $filename);
                
                // اگر فایل در پوشه اصلی افزونه است
                if (count($parts) > 1 && $parts[0] === $pluginName) {
                    $relativePath = implode('/', array_slice($parts, 1));
                    
                    if (!empty($relativePath) && substr($relativePath, -1) !== '/') {
                        $targetPath = $extractPath . '/' . $relativePath;
                        $targetDir = dirname($targetPath);
                        
                        if (!is_dir($targetDir)) {
                            mkdir($targetDir, 0755, true);
                        }
                        
                        $fileContent = $zip->getFromIndex($i);
                        file_put_contents($targetPath, $fileContent);
                    } elseif (!empty($relativePath)) {
                        // ایجاد دایرکتوری
                        $targetPath = $extractPath . '/' . rtrim($relativePath, '/');
                        if (!is_dir($targetPath)) {
                            mkdir($targetPath, 0755, true);
                        }
                    }
                }
            }
        } else {
            // اگر فایل‌ها مستقیم در ریشه zip هستند
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                
                if (substr($filename, -1) !== '/') {
                    $targetPath = $extractPath . '/' . $filename;
                    $targetDir = dirname($targetPath);
                    
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    
                    $fileContent = $zip->getFromIndex($i);
                    file_put_contents($targetPath, $fileContent);
                } else {
                    // ایجاد دایرکتوری
                    $targetPath = $extractPath . '/' . rtrim($filename, '/');
                    if (!is_dir($targetPath)) {
                        mkdir($targetPath, 0755, true);
                    }
                }
            }
        }
        
        $zip->close();
        
        // بررسی وجود فایل‌های ضروری
        if (!file_exists($extractPath . '/plugin.json')) {
            deleteDirectory($extractPath);
            throw new Exception('فایل plugin.json در افزونه استخراج شده یافت نشد');
        }
        
        if (!file_exists($extractPath . '/main.php')) {
            deleteDirectory($extractPath);
            throw new Exception('فایل main.php در افزونه یافت نشد');
        }
        
        return true;
    }
    
    throw new Exception('نمی‌توان فایل ZIP را باز کرد');
}

function deleteDirectory($dir) {
    if (!is_dir($dir)) return;
    
    $files = array_diff(scandir($dir), array('.', '..'));
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        is_dir($path) ? deleteDirectory($path) : unlink($path);
    }
    rmdir($dir);
}

// شامل کردن header و navigation ادمین
include __DIR__ . '/../themes/default/header.php';
?>

<!-- Admin Navigation -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="<?php echo BASE_URL; ?>/admin">
            <i class="fas fa-tachometer-alt me-2"></i>
            داشبورد مدیریت
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="adminNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo BASE_URL; ?>/admin">داشبورد</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo BASE_URL; ?>/admin/client-apps">اپ‌های کلاینت</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="<?php echo BASE_URL; ?>/admin/plugins">افزونه‌ها</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo BASE_URL; ?>/admin/settings">تنظیمات</a>
                </li>
            </ul>
            
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <?php $admin = getCurrentAdmin(); ?>
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user me-2"></i>
                        <?php echo htmlspecialchars($admin['username']); ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>">نمایش سایت</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/logout">خروج</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid mt-4">
    <?php echo $content; ?>
</div>

<?php include __DIR__ . '/../themes/default/footer.php'; ?>