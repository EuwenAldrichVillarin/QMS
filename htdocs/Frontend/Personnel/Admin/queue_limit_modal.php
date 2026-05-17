<!-- Queue Limit Notification Popup -->
<div id="queueLimitNotification" class="fixed top-20 right-6 z-[9999] hidden transform transition-all duration-300 ease-in-out" style="max-width: 400px; display: none;">
    <div class="bg-white rounded-lg shadow-2xl border-2 overflow-hidden" style="border-color: #991B1B;">
        <!-- Notification Header -->
        <div id="queueLimitHeader" class="px-4 py-3 flex items-center justify-between" style="background-color: #FEE2E2; cursor: move; user-select: none;">
            <div class="flex items-center space-x-2">
                <i class="fas fa-grip-vertical text-sm" style="color: #991B1B; opacity: 0.6;"></i>
                <i class="fas fa-exclamation-triangle text-xl" style="color: #991B1B;"></i>
                <h3 class="font-bold text-lg" id="queueLimitTitle" style="color: #991B1B;">Queue Limit Reached</h3>
            </div>
            <div class="flex items-center space-x-2">
                <!-- Minimize Button -->
                <button onclick="minimizeQueueLimitNotification()" 
                        class="rounded p-1 transition" 
                        style="color: #991B1B;"
                        onmouseover="this.style.backgroundColor='#FECACA';"
                        onmouseout="this.style.backgroundColor='transparent';"
                        title="Minimize">
                    <i class="fas fa-minus text-sm"></i>
                </button>
                <!-- Close Button -->
                <button onclick="closeQueueLimitNotification()" 
                        class="rounded p-1 transition" 
                        style="color: #991B1B;"
                        onmouseover="this.style.backgroundColor='#FECACA';"
                        onmouseout="this.style.backgroundColor='transparent';"
                        title="Close">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>
        </div>
        
        <!-- Notification Body -->
        <div id="queueLimitNotificationBody" class="p-4">
            <p class="text-gray-700 mb-4" id="queueLimitMessage">
                The queue number limit has been reached. Please reset the queue number counter to continue.
            </p>
            
            <!-- Queue Type Info -->
            <div class="bg-gray-50 rounded-lg p-3 mb-4" id="queueLimitInfo">
                <!-- Will be populated by JavaScript -->
            </div>
            
            <!-- Action Buttons -->
            <div class="flex justify-end gap-2">
                <button onclick="dismissQueueLimitNotification()" 
                        class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition font-medium text-sm">
                    <i class="fas fa-eye-slash mr-1"></i>
                    Dismiss
                </button>
                <button onclick="resetQueueNumber()" 
                        class="px-4 py-2 bg-blue-900 text-white rounded-lg hover:bg-blue-800 transition font-medium text-sm">
                    <i class="fas fa-check mr-1"></i>
                    Reset Queue
                </button>
            </div>
        </div>
        
        <!-- Minimized State -->
        <div id="queueLimitNotificationMinimized" class="hidden px-4 py-2 flex items-center justify-between" style="background-color: #FEE2E2; cursor: move; user-select: none;">
            <div class="flex items-center space-x-2">
                <i class="fas fa-grip-vertical text-xs" style="color: #991B1B; opacity: 0.6;"></i>
                <i class="fas fa-exclamation-triangle" style="color: #991B1B;"></i>
                <span class="font-medium text-sm" style="color: #991B1B;">Queue Limit Reached</span>
            </div>
            <button onclick="expandQueueLimitNotification()" 
                    class="rounded p-1 transition" 
                    style="color: #991B1B;"
                    onmouseover="this.style.backgroundColor='#FECACA';"
                    onmouseout="this.style.backgroundColor='transparent';"
                    title="Expand">
                <i class="fas fa-chevron-up text-sm"></i>
            </button>
        </div>
    </div>
</div>

<style>
    #queueLimitNotification {
        animation: slideInRight 0.3s ease-out;
    }
    
    #queueLimitNotification.hidden {
        display: none !important;
    }
    
    #queueLimitNotification.minimized {
        animation: none;
    }
    
    #queueLimitNotification.dragging {
        transition: none !important;
        cursor: move;
    }
    
    #queueLimitHeader:hover {
        background-color: #FECACA !important;
    }
    
    @keyframes slideInRight {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
</style>

<script>
let queueLimitCheckInterval = null;
let queueLimitNotificationState = {
    isMinimized: false,
    isDismissed: false,
    isDragging: false,
    dragOffset: { x: 0, y: 0 }
};

// Check queue limit status
function checkQueueLimit() {
    console.log('Checking queue limit...');
    fetch('check_queue_limit.php')
        .then(response => {
            console.log('Response status:', response.status);
            if (!response.ok) {
                throw new Error('Network response was not ok: ' + response.status);
            }
            return response.json();
        })
        .then(data => {
            console.log('Queue limit check result:', data);
            if (data && data.success && data.limits_reached) {
                const limits = data.limits_reached;
                const queueLimit = data.queue_limit;
                
                if (limits.regular || limits.priority) {
                    // Only show if not dismissed
                    if (!queueLimitNotificationState.isDismissed) {
                        console.log('Showing notification for limits:', limits);
                        showQueueLimitNotification(limits, queueLimit);
                    } else {
                        console.log('Notification dismissed, not showing');
                    }
                } else {
                    hideQueueLimitNotification();
                    // Reset dismissed state when limit is no longer reached
                    queueLimitNotificationState.isDismissed = false;
                }
            } else {
                console.log('No limits reached, hiding notification');
                hideQueueLimitNotification();
                // Reset dismissed state when limit is no longer reached
                queueLimitNotificationState.isDismissed = false;
            }
        })
        .catch(error => {
            console.error('Error checking queue limit:', error);
            // Don't hide on error - might be temporary network issue
        });
}

// Show queue limit notification
function showQueueLimitNotification(limits, queueLimit) {
    const notification = document.getElementById('queueLimitNotification');
    if (!notification) {
        console.error('Queue limit notification element not found');
        return;
    }
    
    const title = document.getElementById('queueLimitTitle');
    const message = document.getElementById('queueLimitMessage');
    const info = document.getElementById('queueLimitInfo');
    
    if (!title || !message || !info) {
        console.error('Queue limit notification elements not found');
        return;
    }
    
    let affectedTypes = [];
    if (limits.regular) affectedTypes.push('Regular');
    if (limits.priority) affectedTypes.push('Priority');
    
    title.textContent = 'Queue Limit Reached';
    message.textContent = `The queue number limit (${queueLimit}) has been reached for ${affectedTypes.join(' and ')} queue${affectedTypes.length > 1 ? 's' : ''}. Please reset the queue number counter to continue.`;
    
            let infoHTML = '<div class="space-y-2">';
            if (limits.regular) {
                infoHTML += '<div class="flex items-center justify-between"><span class="font-medium text-gray-700 text-sm">Regular Queue:</span><span class="font-bold text-sm" style="color: #991B1B;">Limit Reached</span></div>';
            }
            if (limits.priority) {
                infoHTML += '<div class="flex items-center justify-between"><span class="font-medium text-gray-700 text-sm">Priority Queue:</span><span class="font-bold text-sm" style="color: #991B1B;">Limit Reached</span></div>';
            }
            infoHTML += '</div>';
            info.innerHTML = infoHTML;
    
    // Reset minimized state
    queueLimitNotificationState.isMinimized = false;
    const body = document.getElementById('queueLimitNotificationBody');
    const minimized = document.getElementById('queueLimitNotificationMinimized');
    
    if (body) body.classList.remove('hidden');
    if (minimized) minimized.classList.add('hidden');
    
    // Force show the notification
    notification.classList.remove('minimized', 'hidden');
    notification.style.display = 'block';
    
    console.log('Queue limit notification shown', { limits, queueLimit });
}

// Hide queue limit notification
function hideQueueLimitNotification() {
    const notification = document.getElementById('queueLimitNotification');
    if (notification) {
        notification.classList.add('hidden');
        notification.style.display = 'none';
    }
}

// Minimize queue limit notification
function minimizeQueueLimitNotification() {
    const notification = document.getElementById('queueLimitNotification');
    const body = document.getElementById('queueLimitNotificationBody');
    const minimized = document.getElementById('queueLimitNotificationMinimized');
    
    if (notification && body && minimized) {
        body.classList.add('hidden');
        minimized.classList.remove('hidden');
        notification.classList.add('minimized');
        queueLimitNotificationState.isMinimized = true;
    }
}

// Expand queue limit notification
function expandQueueLimitNotification() {
    const notification = document.getElementById('queueLimitNotification');
    const body = document.getElementById('queueLimitNotificationBody');
    const minimized = document.getElementById('queueLimitNotificationMinimized');
    
    if (notification && body && minimized) {
        body.classList.remove('hidden');
        minimized.classList.add('hidden');
        notification.classList.remove('minimized');
        queueLimitNotificationState.isMinimized = false;
    }
}

// Close queue limit notification (X button)
function closeQueueLimitNotification() {
    hideQueueLimitNotification();
    queueLimitNotificationState.isDismissed = true;
}

// Dismiss queue limit notification (Dismiss button)
function dismissQueueLimitNotification() {
    hideQueueLimitNotification();
    queueLimitNotificationState.isDismissed = true;
}

// Reset queue number
function resetQueueNumber() {
    fetch('check_queue_limit.php')
        .then(response => response.json())
        .then(data => {
            if (data.success && data.limits_reached) {
                const limits = data.limits_reached;
                const resetPromises = [];
                
                if (limits.regular) {
                    resetPromises.push(
                        fetch('reset_queue_number.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({ queue_type: 'regular' })
                        })
                    );
                }
                
                if (limits.priority) {
                    resetPromises.push(
                        fetch('reset_queue_number.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({ queue_type: 'priority' })
                        })
                    );
                }
                
                Promise.all(resetPromises)
                    .then(responses => Promise.all(responses.map(r => r.json())))
                    .then(results => {
                        const allSuccess = results.every(r => r.success);
                        if (allSuccess) {
                            // Hide notification immediately
                            hideQueueLimitNotification();
                            queueLimitNotificationState.isDismissed = true;
                            
                            // Re-check limits after a short delay to update status
                            setTimeout(() => {
                                checkQueueLimit();
                            }, 500);
                            
                            // Refresh the page after a longer delay to ensure everything is updated
                            setTimeout(() => {
                                window.location.reload();
                            }, 1500);
                        } else {
                            alert('Failed to reset queue numbers. Please try again.');
                        }
                    })
                    .catch(error => {
                        console.error('Error resetting queue numbers:', error);
                        alert('An error occurred while resetting queue numbers.');
                    });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred. Please try again.');
        });
}

// Drag functionality for notification
function initDragFunctionality() {
    const notification = document.getElementById('queueLimitNotification');
    const header = document.getElementById('queueLimitHeader');
    const minimized = document.getElementById('queueLimitNotificationMinimized');
    
    if (!notification) return;
    
    // Function to handle drag start
    function handleDragStart(e) {
        // Don't start drag if clicking on buttons
        if (e.target.closest('button')) {
            return;
        }
        
        queueLimitNotificationState.isDragging = true;
        notification.classList.add('dragging');
        
        // Get current position
        const rect = notification.getBoundingClientRect();
        queueLimitNotificationState.dragOffset.x = e.clientX - rect.left;
        queueLimitNotificationState.dragOffset.y = e.clientY - rect.top;
        
        // Prevent text selection
        e.preventDefault();
    }
    
    // Prevent dragging on buttons
    if (header) {
        const headerButtons = header.querySelectorAll('button');
        headerButtons.forEach(button => {
            button.addEventListener('mousedown', (e) => {
                e.stopPropagation();
            });
        });
        
        // Mouse down on header
        header.addEventListener('mousedown', handleDragStart);
    }
    
    // Also make minimized state draggable
    if (minimized) {
        const minimizedButtons = minimized.querySelectorAll('button');
        minimizedButtons.forEach(button => {
            button.addEventListener('mousedown', (e) => {
                e.stopPropagation();
            });
        });
        
        minimized.addEventListener('mousedown', handleDragStart);
    }
    
    // Mouse move
    document.addEventListener('mousemove', (e) => {
        if (!queueLimitNotificationState.isDragging) return;
        
        const notification = document.getElementById('queueLimitNotification');
        if (!notification) return;
        
        // Calculate new position
        let newX = e.clientX - queueLimitNotificationState.dragOffset.x;
        let newY = e.clientY - queueLimitNotificationState.dragOffset.y;
        
        // Keep within viewport bounds
        const maxX = window.innerWidth - notification.offsetWidth;
        const maxY = window.innerHeight - notification.offsetHeight;
        
        newX = Math.max(0, Math.min(newX, maxX));
        newY = Math.max(0, Math.min(newY, maxY));
        
        // Update position
        notification.style.left = newX + 'px';
        notification.style.top = newY + 'px';
        notification.style.right = 'auto';
        notification.style.bottom = 'auto';
    });
    
    // Mouse up
    document.addEventListener('mouseup', () => {
        if (queueLimitNotificationState.isDragging) {
            queueLimitNotificationState.isDragging = false;
            const notification = document.getElementById('queueLimitNotification');
            if (notification) {
                notification.classList.remove('dragging');
            }
        }
    });
}

// Initialize queue limit checker
function initQueueLimitChecker() {
    console.log('Queue limit checker initializing...');
    console.log('Notification element exists:', !!document.getElementById('queueLimitNotification'));
    
    // Initialize drag functionality
    initDragFunctionality();
    
    // Check immediately
    checkQueueLimit();
    
    // Check every 30 seconds
    if (queueLimitCheckInterval) {
        clearInterval(queueLimitCheckInterval);
    }
    queueLimitCheckInterval = setInterval(checkQueueLimit, 30000);
}

// Start checking queue limit on page load
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() {
        console.log('DOMContentLoaded fired');
        setTimeout(initQueueLimitChecker, 500);
    });
} else {
    // DOM already loaded
    console.log('DOM already loaded');
    setTimeout(initQueueLimitChecker, 500);
}

// Also listen for DOMContentLoaded as backup
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOMContentLoaded backup listener fired');
    if (!queueLimitCheckInterval) {
        setTimeout(initQueueLimitChecker, 500);
    }
});

// Clean up interval on page unload
window.addEventListener('beforeunload', function() {
    if (queueLimitCheckInterval) {
        clearInterval(queueLimitCheckInterval);
    }
});
</script>

