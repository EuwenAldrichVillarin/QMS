<?php
// Show admin initials in the header avatar
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminInitials = 'AD';
if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
    $name = trim((string)($_SESSION['user']['fullName'] ?? ''));
    if ($name === '' && isset($_SESSION['user']['studentId'])) {
        $name = (string)$_SESSION['user']['studentId'];
    }
    if ($name !== '') {
        // Expected format: "Lastname, Firstname Middlename."
        $lastName = '';
        $givenNames = [];

        if (strpos($name, ',') !== false) {
            [$lastPart, $rest] = array_map('trim', explode(',', $name, 2));
            $lastName = $lastPart;
            // Split remaining part into given-name pieces, stripping trailing dots
            $givenParts = preg_split('/\s+/', $rest);
            foreach ($givenParts as $p) {
                $clean = trim($p, " \t\n\r\0\x0B.");
                if ($clean !== '') {
                    $givenNames[] = $clean;
                }
            }
            $firstInitial = '';
            $secondInitial = '';
            if (count($givenNames) >= 2) {
                $firstInitial = mb_substr($givenNames[0], 0, 1, 'UTF-8');
                $secondInitial = mb_substr($givenNames[1], 0, 1, 'UTF-8');
            } elseif (count($givenNames) === 1) {
                $firstInitial = mb_substr($givenNames[0], 0, 1, 'UTF-8');
                $secondInitial = mb_substr($lastName, 0, 1, 'UTF-8');
            }
            if ($firstInitial !== '' && $secondInitial !== '') {
                $adminInitials = strtoupper($firstInitial . $secondInitial);
            }
        } else {
            // Fallback: no comma, treat as words: first = given, last = last word
            $parts = preg_split('/\s+/', $name);
            if (count($parts) > 1) {
                $firstInitial = mb_substr($parts[0], 0, 1, 'UTF-8');
                $secondInitial = mb_substr($parts[1], 0, 1, 'UTF-8');
                $adminInitials = strtoupper($firstInitial . $secondInitial);
            } elseif (count($parts) === 1) {
                $adminInitials = strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'));
            }
        }
    }
}
?>

<?php
// Admin Header Component for SeQueueR
?>
<header class="bg-white border-b border-gray-200 shadow-sm sticky top-0 z-50">
    <div class="flex items-center justify-between py-3 px-6 md:px-10 mx-4 md:mx-8 lg:mx-12">
            <!-- Logo and Application Name Section -->
            <div class="flex items-center space-x-4">
                <!-- University Seal Logo -->
                <img alt="University of Cebu Student Affairs circular seal" class="h-12 w-12 rounded-full object-cover" src="/Frontend/Assests/SAO.png"/>
                
                <!-- Application Name -->
                <div class="leading-tight">
                    <h1 class="text-blue-900 font-bold text-xl -mb-1">SeQueueR</h1>
                    <p class="text-gray-600 text-sm">UC Student Affairs</p>
                </div>
            </div>
            
            <!-- Navigation Tabs -->
            <nav class="flex items-center space-x-1">
                <!-- Dashboard Tab -->
                <a href="Dashboard.php" class="nav-tab flex items-center space-x-2 px-4 py-2 rounded-lg transition-colors" id="dashboardTab">
                    <i class="fas fa-home nav-icon text-gray-600"></i>
                    <span class="nav-text text-gray-600 font-medium">Dashboard</span>
                </a>
                
                <!-- Queue Management Tab: always accessible; serving actions may be limited -->
                <a href="Queue.php" class="nav-tab flex items-center space-x-2 px-4 py-2 rounded-lg transition-colors" id="queueTab">
                    <i class="fas fa-clipboard-list nav-icon text-gray-600"></i>
                    <span class="nav-text text-gray-600 font-medium">Queue Management</span>
                </a>
                
                <!-- Queue History Tab -->
                <a href="History.php" class="nav-tab flex items-center space-x-2 px-4 py-2 rounded-lg transition-colors" id="historyTab">
                    <i class="fas fa-history nav-icon text-gray-600"></i>
                    <span class="nav-text text-gray-600 font-medium">Queue History</span>
                </a>
                
                <!-- Account Management Tab -->
                <a href="User.php" class="nav-tab flex items-center space-x-2 px-4 py-2 rounded-lg transition-colors" id="userTab">
                    <i class="fas fa-user-plus nav-icon text-gray-600"></i>
                    <span class="nav-text text-gray-600 font-medium">Account Management</span>
                </a>
            </nav>
            
            <!-- User Profile Section -->
            <div class="flex items-center space-x-3 relative">
                <!-- User Profile Initials -->
                <div class="relative">
                    <button id="userProfileImage"
                            class="w-10 h-10 rounded-full border-2 border-gray-200 bg-blue-900 text-white font-semibold flex items-center justify-center cursor-pointer hover:border-blue-500 transition-colors select-none"
                            onclick="toggleUserDropdown()">
                        <?php echo htmlspecialchars($adminInitials, ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                </div>
                
                <!-- Dropdown Arrow -->
                <button id="userDropdownBtn" class="text-gray-400 hover:text-gray-600 transition-colors" onclick="toggleUserDropdown()">
                    <i class="fas fa-chevron-down text-sm transition-transform" id="profileArrow"></i>
                </button>
                
                <!-- User Dropdown Menu (Hidden by default, anchored to header) -->
                <div id="userDropdown" class="absolute right-0 top-12 w-64 bg-white rounded-lg shadow-lg border border-gray-200 hidden z-50">
                    <div class="p-3">
                        <button onclick="window.location.href='Settings.php'" class="w-full flex items-center space-x-3 px-4 py-3 text-left text-gray-700 bg-blue-100 hover:bg-blue-200 transition rounded-lg mb-2">
                            <i class="fas fa-cog text-xl"></i>
                            <span class="font-medium text-lg">Settings</span>
                        </button>
                        <button onclick="showLogoutModal()" class="w-full flex items-center space-x-3 px-4 py-3 text-left text-gray-700 hover:bg-gray-100 transition rounded-lg">
                            <i class="fas fa-sign-out-alt text-xl"></i>
                            <span class="font-medium text-lg">Logout</span>
                        </button>
                    </div>
                </div>
            </div>
    </div>
</header>

<!-- Logout Confirmation Modal -->
<div id="logoutModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-[9999]" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; width: 100vw; height: 100vh; margin: 0; padding: 0;">
    <div id="logoutModalContent" class="bg-white rounded-lg shadow-xl p-6 max-w-md mx-4 relative" style="position: relative; margin: auto; width: auto; min-width: 300px; max-width: 28rem;">
        <div class="flex items-center justify-center mb-4">
            <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                <i class="fas fa-exclamation-triangle text-yellow-600 text-2xl"></i>
            </div>
        </div>
        <h3 class="text-xl font-bold text-gray-900 text-center mb-2">Logout Confirmation</h3>
        <p class="text-gray-600 text-center mb-6">Are you sure you want to Logout?</p>
        <div class="flex justify-center gap-3">
            <button type="button" id="logoutModalNoBtn"
                    class="border border-blue-500 text-blue-500 rounded-md text-sm hover:bg-blue-50 transition font-medium" 
                    style="padding: 8px 24px; width: 120px; height: 36px;">
                No
            </button>
            <button type="button" id="logoutModalYesBtn"
                    class="bg-blue-900 text-white rounded-md text-sm hover:bg-blue-800 transition font-medium" 
                    style="padding: 8px 24px; width: 120px; height: 36px;">
                Yes
            </button>
        </div>
    </div>
</div>

<style>
    /* Global smooth navigation styles */
    * {
        box-sizing: border-box;
    }
    
    html {
        scroll-behavior: smooth;
    }
    
    body {
        transition: opacity 0.2s ease-in-out;
    }
    
    /* Navigation tab styles */
    .nav-tab {
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        border-bottom: 2px solid transparent;
        position: relative;
        transform: translateZ(0); /* Hardware acceleration */
        will-change: background-color, color, border-color;
    }
    
    .nav-tab:hover {
        background-color: #f3f4f6;
        transform: translateY(-1px);
    }
    
    .nav-tab.active {
        background-color: #dbeafe;
        border-bottom-color: #1e40af;
        transform: translateY(0);
    }
    
    .nav-tab.active .nav-icon,
    .nav-tab.active .nav-text {
        color: #1e40af !important;
    }
    
    .nav-tab:not(.active) .nav-icon,
    .nav-tab:not(.active) .nav-text {
        color: #6b7280;
    }
    
    /* Disabled tab styling */
    .nav-tab-disabled {
        cursor: not-allowed !important;
        pointer-events: auto !important;
        opacity: 0.5;
        background-color: #f9fafb;
    }
    
    .nav-tab-disabled:hover {
        background-color: #f9fafb;
    }
    
    /* Prevent layout shifts */
    .nav-tab i, .nav-tab span {
        display: inline-block;
        vertical-align: middle;
    }
    
    /* Loading state for navigation */
    .nav-tab.loading {
        opacity: 0.7;
        pointer-events: none;
    }
    
    /* Smooth page transitions */
    .page-transition {
        opacity: 0;
        transform: translateY(10px);
        transition: opacity 0.3s ease-in-out, transform 0.3s ease-in-out;
    }
    
    .page-transition.loaded {
        opacity: 1;
        transform: translateY(0);
    }
    
    /* Loading spinner */
    .loading-spinner {
        display: inline-block;
        width: 16px;
        height: 16px;
        border: 2px solid #f3f3f3;
        border-top: 2px solid #1e40af;
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }
    
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
    
    /* Logout Modal - Ensure centered on all screen resolutions */
    #logoutModal {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100vw !important;
        height: 100vh !important;
        margin: 0 !important;
        padding: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        z-index: 9999 !important;
        overflow: hidden !important;
        touch-action: none !important;
    }
    
    #logoutModal.hidden {
        display: none !important;
    }
    
    body.modal-open {
        overflow: hidden !important;
        position: fixed !important;
        width: 100% !important;
        height: 100% !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        touch-action: none !important;
        -webkit-overflow-scrolling: none !important;
    }
    
    html.modal-open {
        overflow: hidden !important;
        position: fixed !important;
        width: 100% !important;
        height: 100% !important;
        touch-action: none !important;
    }
    
    html.modal-open body {
        overflow: hidden !important;
        position: fixed !important;
    }
    
    #logoutModal > div {
        position: relative !important;
        margin: auto !important;
        max-width: 28rem !important;
        width: auto !important;
        min-width: 300px;
        z-index: 10001 !important;
    }
    
    #logoutModal button {
        cursor: pointer !important;
        pointer-events: auto !important;
        position: relative !important;
        z-index: 10000 !important;
        user-select: none !important;
    }
    
    #logoutModal button:hover {
        opacity: 0.9;
    }
    
    #logoutModal button:active {
        transform: scale(0.98);
    }
    
    @media (max-width: 640px) {
        #logoutModal > div {
            max-width: 90% !important;
            min-width: 280px;
            margin: 1rem !important;
        }
    }
</style>

<script>
    // Backend-ready JavaScript for Admin Header
    let currentUser = null;
    
    // Initialize the header
    document.addEventListener('DOMContentLoaded', function() {
        loadUserProfile();
        setupEventListeners();
        initPageTransition();
        // Use requestAnimationFrame to ensure DOM is fully ready
        requestAnimationFrame(updateActiveTab);
    });
    
    // Load user profile from backend
    function loadUserProfile() {
        // TODO: Replace with actual API call
        fetch('/api/admin/user/profile')
            .then(response => response.json())
            .then(data => {
                currentUser = data;
                updateUserDisplay();
            })
            .catch(error => {
                console.log('No backend connection yet - using default user');
                // Default user data when no backend
                currentUser = {
                    name: 'Admin User',
                    role: 'Administrator',
                    profileImage: 'https://placehold.co/40x40/4f46e5/ffffff?text=U'
                };
                updateUserDisplay();
            });
    }
    
    // Update user display elements
    function updateUserDisplay() {
        if (currentUser) {
            // Only update elements that exist
            const userNameElement = document.getElementById('userName');
            const userRoleElement = document.getElementById('userRole');
            const userProfileImageElement = document.getElementById('userProfileImage');
            
            if (userNameElement) userNameElement.textContent = currentUser.name || 'Admin User';
            if (userRoleElement) userRoleElement.textContent = currentUser.role || 'Administrator';
            if (userProfileImageElement) userProfileImageElement.src = currentUser.profileImage || 'https://placehold.co/40x40/4f46e5/ffffff?text=U';
        }
    }
    
    // Setup event listeners
    function setupEventListeners() {
        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdown');
            const dropdownBtn = document.getElementById('userDropdownBtn');
            const profileImage = document.getElementById('userProfileImage');
            
            // Check if click is outside the dropdown, button, and profile image
            if (!dropdown.contains(event.target) && 
                !dropdownBtn.contains(event.target) && 
                event.target !== profileImage &&
                !event.target.closest('#userDropdownBtn') &&
                !event.target.closest('#userProfileImage')) {
                closeUserDropdown();
            }
        });
        
        // Add smooth navigation with loading states
        document.querySelectorAll('.nav-tab').forEach(tab => {
            tab.addEventListener('click', function(e) {
                // Add loading state
                this.classList.add('loading');
                
                // Add loading spinner
                const originalContent = this.innerHTML;
                this.innerHTML = '<div class="loading-spinner"></div>';
                
                // Preload the target page
                const href = this.getAttribute('href');
                if (href) {
                    preloadPage(href);
                }
                
                // Smooth page transition
                setTimeout(() => {
                    // Restore original content
                    this.innerHTML = originalContent;
                    this.classList.remove('loading');
                }, 300);
            });
            
            // Preload on hover
            tab.addEventListener('mouseenter', function() {
                const href = this.getAttribute('href');
                if (href) {
                    preloadPage(href);
                }
            });
        });
    }
    
    // Preload page for faster navigation
    function preloadPage(url) {
        if (preloadPage.cache && preloadPage.cache[url]) {
            return; // Already preloaded
        }
        
        if (!preloadPage.cache) {
            preloadPage.cache = {};
        }
        
        // Create a hidden link to preload the page
        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.href = url;
        document.head.appendChild(link);
        
        preloadPage.cache[url] = true;
    }
    
    // Smooth page load animation
    function initPageTransition() {
        document.body.classList.add('page-transition');
        
        // Trigger loaded state after a short delay
        requestAnimationFrame(() => {
            document.body.classList.add('loaded');
        });
    }
    
    // Update active tab based on current page
    function updateActiveTab() {
        const currentPage = window.location.pathname.split('/').pop();
        
        // Remove active class from all tabs
        document.querySelectorAll('.nav-tab').forEach(tab => {
            tab.classList.remove('active');
        });
        
        // Add active class to current page tab
        const activeTab = document.querySelector(`a[href="${currentPage}"]`);
        if (activeTab) {
            activeTab.classList.add('active');
        }
    }
    
    // Toggle user dropdown
    function toggleUserDropdown(event) {
        if (event) {
            event.stopPropagation();
        }
        
        const dropdown = document.getElementById('userDropdown');
        const arrow = document.getElementById('profileArrow');
        
        if (dropdown.classList.contains('hidden')) {
            openUserDropdown();
            arrow.style.transform = 'rotate(180deg)';
        } else {
            closeUserDropdown();
            arrow.style.transform = 'rotate(0deg)';
        }
    }
    
    // Make function globally available
    window.toggleUserDropdown = toggleUserDropdown;
    
    // Open user dropdown
    function openUserDropdown() {
        document.getElementById('userDropdown').classList.remove('hidden');
    }
    
    // Close user dropdown
    function closeUserDropdown() {
        document.getElementById('userDropdown').classList.add('hidden');
        document.getElementById('profileArrow').style.transform = 'rotate(0deg)';
    }
    
    // Store original scroll position
    let scrollPosition = 0;
    let isLogoutModalOpen = false;
    
    // Show logout modal
    function showLogoutModal() {
        const modal = document.getElementById('logoutModal');
        if (!modal || isLogoutModalOpen) return;
        
        // Save current scroll position
        scrollPosition = window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
        
        modal.classList.remove('hidden');
        isLogoutModalOpen = true;
        // Close dropdown
        const userDropdown = document.getElementById('userDropdown');
        const profileArrow = document.getElementById('profileArrow');
        if (userDropdown) userDropdown.classList.add('hidden');
        if (profileArrow) profileArrow.style.transform = 'rotate(0deg)';
        
        // Prevent body scrolling when modal is open - use multiple methods
        document.body.classList.add('modal-open');
        document.documentElement.classList.add('modal-open');
        document.body.style.overflow = 'hidden';
        document.body.style.position = 'fixed';
        document.body.style.top = '-' + scrollPosition + 'px';
        document.body.style.left = '0';
        document.body.style.right = '0';
        document.body.style.width = '100%';
        document.body.style.height = '100%';
        document.documentElement.style.overflow = 'hidden';
        document.documentElement.style.position = 'fixed';
        document.documentElement.style.width = '100%';
        document.documentElement.style.height = '100%';
        
        // Prevent touch scrolling on mobile
        document.body.style.touchAction = 'none';
        document.documentElement.style.touchAction = 'none';
    }
    
    // Close logout modal
    function closeLogoutModal() {
        const modal = document.getElementById('logoutModal');
        if (!modal || !isLogoutModalOpen) return;
        
        modal.classList.add('hidden');
        isLogoutModalOpen = false;
        
        // Restore body scrolling when modal is closed
        document.body.classList.remove('modal-open');
        document.documentElement.classList.remove('modal-open');
        document.body.style.overflow = '';
        document.body.style.position = '';
        document.body.style.top = '';
        document.body.style.left = '';
        document.body.style.right = '';
        document.body.style.width = '';
        document.body.style.height = '';
        document.body.style.touchAction = '';
        document.documentElement.style.overflow = '';
        document.documentElement.style.position = '';
        document.documentElement.style.width = '';
        document.documentElement.style.height = '';
        document.documentElement.style.touchAction = '';
        
        // Restore scroll position
        window.scrollTo(0, scrollPosition);
    }
    
    // Confirm logout
    function confirmLogout() {
        // Ensure modal state is cleaned up before redirect
        if (isLogoutModalOpen) {
            closeLogoutModal();
        } else {
            document.body.classList.remove('modal-open');
            document.documentElement.classList.remove('modal-open');
            document.body.style.overflow = '';
            document.body.style.position = '';
            document.body.style.top = '';
            document.body.style.width = '';
            document.documentElement.style.overflow = '';
        }
        // Stop activity interval immediately before logout to prevent any more updates
        if (activityInterval) {
            clearInterval(activityInterval);
            activityInterval = null;
            console.log('Stopped activity updates before logout');
        }
        // Redirect to logout handler which clears session
        window.location.href = '../Logout.php';
    }
    
    // Make functions globally available
    window.showLogoutModal = showLogoutModal;
    window.closeLogoutModal = closeLogoutModal;
    window.confirmLogout = confirmLogout;
    
    // Setup logout modal event handlers - prevent duplicate listeners
    let logoutModalHandlersSetup = false;
    function setupLogoutModalHandlers() {
        if (logoutModalHandlersSetup) return; // Prevent duplicate setup
        
        const modal = document.getElementById('logoutModal');
        const modalContent = document.getElementById('logoutModalContent');
        const noButton = document.getElementById('logoutModalNoBtn');
        const yesButton = document.getElementById('logoutModalYesBtn');
        if (!modal || !modalContent || !noButton || !yesButton) {
            // If elements don't exist yet, try again after a short delay
            setTimeout(setupLogoutModalHandlers, 100);
            return;
        }
        
        logoutModalHandlersSetup = true;
        
        // Click outside modal to close
        modal.addEventListener('click', function modalClickHandler(e) {
            if (e.target === modal) {
                closeLogoutModal();
            }
        });
        
        // Prevent clicks inside modal content from closing modal
        modalContent.addEventListener('click', function(e) {
            e.stopPropagation();
        });
        
        // Button handlers
        noButton.addEventListener('click', function(e) {
            e.preventDefault();
            closeLogoutModal();
        });
        
        yesButton.addEventListener('click', function(e) {
            e.preventDefault();
            confirmLogout();
        });
        
        // Close on Escape key
        function handleEscapeKey(e) {
            if ((e.key === 'Escape' || e.keyCode === 27) && modal && !modal.classList.contains('hidden')) {
                e.preventDefault();
                closeLogoutModal();
            }
        }
        document.addEventListener('keydown', handleEscapeKey, true);
    }
    
    // Setup handlers when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupLogoutModalHandlers);
    } else {
        setupLogoutModalHandlers();
    }
    
    // Auto-refresh user profile every 5 minutes
    setInterval(loadUserProfile, 300000);
    
    // Keep-alive function to update LastActivity
    let activityInterval = null;
    function updateActivity() {
        fetch('../keepalive.php')
            .then(response => {
                // If unauthorized (401), user is logged out - stop the interval immediately
                if (response.status === 401) {
                    console.log('User logged out, stopping activity updates');
                    if (activityInterval) {
                        clearInterval(activityInterval);
                        activityInterval = null;
                    }
                    // Redirect to login if on a protected page
                    if (window.location.pathname.includes('Admin/') || 
                        window.location.pathname.includes('Working/')) {
                        window.location.href = '../Signin.php';
                    }
                    // Return early, don't try to parse JSON
                    throw new Error('Unauthorized - session expired');
                }
                if (!response.ok) {
                    throw new Error('Activity update failed: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                if (data && data.success) {
                    console.log('Activity updated');
                } else if (data && !data.success) {
                    // If keepalive fails, stop the interval
                    console.log('Activity update failed, stopping interval');
                    if (activityInterval) {
                        clearInterval(activityInterval);
                        activityInterval = null;
                    }
                }
            })
            .catch(error => {
                // Only log non-401 errors (401 is expected on logout)
                if (!error.message.includes('Unauthorized')) {
                    console.error('Activity update failed:', error);
                }
                // On error, stop the interval to prevent repeated failed requests
                if (activityInterval) {
                    clearInterval(activityInterval);
                    activityInterval = null;
                }
            });
    }
    
    // Update activity on page load
    updateActivity();
    
    // Update activity every 2 minutes (120000 ms) while user is on the page
    activityInterval = setInterval(updateActivity, 120000);
    
    // Stop interval before page unload
    window.addEventListener('beforeunload', function() {
        if (activityInterval) {
            clearInterval(activityInterval);
            activityInterval = null;
        }
    });
</script>