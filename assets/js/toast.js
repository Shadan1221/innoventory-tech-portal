/**
 * Toast Notification System
 * Displays non-intrusive notifications for user actions
 */

class ToastManager {
    constructor() {
        this.container = null;
        this.initContainer();
    }

    initContainer() {
        // Check if container already exists
        if (!document.getElementById('toast-container')) {
            this.container = document.createElement('div');
            this.container.id = 'toast-container';
            
            // Wait for document.body to exist if it doesn't yet
            if (document.body) {
                document.body.appendChild(this.container);
            } else {
                // If body doesn't exist yet, defer until it does
                document.addEventListener('DOMContentLoaded', () => {
                    if (document.body && !document.getElementById('toast-container')) {
                        document.body.appendChild(this.container);
                    }
                });
            }
        } else {
            this.container = document.getElementById('toast-container');
        }
    }

    show(message, type = 'info', duration = 5000) {
        console.log(`🔔 Showing ${type} toast:`, message);
        
        // Ensure container exists before showing toast
        if (!this.container || !document.getElementById('toast-container')) {
            console.log('Container missing, reinitializing...');
            this.initContainer();
        }
        
        // If container still doesn't exist, create it in body
        if (!this.container && document.body) {
            console.log('Creating container in body...');
            this.container = document.createElement('div');
            this.container.id = 'toast-container';
            document.body.appendChild(this.container);
        }
        
        // Abort if we can't get a container
        if (!this.container) {
            console.error('Failed to create toast container');
            return;
        }
        
        const toastId = 'toast-' + Date.now();
        
        const toast = document.createElement('div');
        toast.id = toastId;
        toast.className = `toast toast-${type}`;
        
        const icon = this.getIcon(type);
        const bgColor = this.getBgColor(type);
        const borderColor = this.getBorderColor(type);
        
        toast.innerHTML = `
            <div class="toast-content" style="display: flex; align-items: center; gap: 12px;">
                <span class="toast-icon" style="flex-shrink: 0;">${icon}</span>
                <span class="toast-message">${this.escapeHtml(message)}</span>
                <button class="toast-close" onclick="document.getElementById('${toastId}').remove();" style="background: none; border: none; cursor: pointer; color: inherit; font-size: 18px; padding: 0; margin-left: auto; flex-shrink: 0;">×</button>
            </div>
        `;
        
        toast.style.cssText = `
            background-color: ${bgColor};
            border-left: 4px solid ${borderColor};
            color: var(--text-color);
            padding: 16px 20px;
            margin-bottom: 12px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            animation: slideIn 0.3s ease-out;
            font-size: 15px;
            line-height: 1.5;
        `;
        
        this.container.appendChild(toast);
        console.log('✓ Toast element added to container');
        
        if (duration > 0) {
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.style.animation = 'slideOut 0.3s ease-in forwards';
                    setTimeout(() => toast.remove(), 300);
                }
            }, duration);
        }
    }

    success(message, duration = 5000) {
        this.show(message, 'success', duration);
    }

    error(message, duration = 5000) {
        this.show(message, 'error', duration);
    }

    info(message, duration = 5000) {
        this.show(message, 'info', duration);
    }

    warning(message, duration = 5000) {
        this.show(message, 'warning', duration);
    }

    getIcon(type) {
        const icons = {
            success: '<svg style="width: 20px; height: 20px; fill: #10b981;" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"/></svg>',
            error: '<svg style="width: 20px; height: 20px; fill: #ef4444;" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12 19 6.41z"/></svg>',
            warning: '<svg style="width: 20px; height: 20px; fill: #f59e0b;" viewBox="0 0 24 24"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>',
            info: '<svg style="width: 20px; height: 20px; fill: #3b82f6;" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>'
        };
        return icons[type] || icons.info;
    }

    getBgColor(type) {
        const colors = {
            success: 'var(--card-bg)',
            error: 'var(--card-bg)',
            warning: 'var(--card-bg)',
            info: 'var(--card-bg)'
        };
        return colors[type] || colors.info;
    }

    getBorderColor(type) {
        const colors = {
            success: '#10b981',
            error: '#ef4444',
            warning: '#f59e0b',
            info: '#3b82f6'
        };
        return colors[type] || colors.info;
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize global toast instance, deferring if document.body doesn't exist yet
let toast;

function initToast() {
    if (!toast && document.body) {
        toast = new ToastManager();
        console.log('✓ Toast initialized successfully');
    }
}

// Try to initialize immediately
if (document.body) {
    toast = new ToastManager();
    console.log('✓ Toast initialized in head');
} else {
    // If body doesn't exist, wait for it
    console.log('⏳ Waiting for DOM to initialize toast...');
    document.addEventListener('DOMContentLoaded', initToast);
}

// Add animations to stylesheet if not already present
function addToastStyles() {
    if (!document.getElementById('toast-animations')) {
        const style = document.createElement('style');
        style.id = 'toast-animations';
        style.innerHTML = `
        #toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            max-width: 500px;
            pointer-events: none;
        }
        
        .toast {
            pointer-events: auto;
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(400px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        @keyframes slideOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(400px);
                opacity: 0;
            }
        }
        
        @media (max-width: 640px) {
            #toast-container {
                left: 10px;
                right: 10px;
                max-width: none;
            }
        }
        `;
        
        if (document.head) {
            document.head.appendChild(style);
            console.log('✓ Toast animations added to head');
        } else {
            document.addEventListener('DOMContentLoaded', () => {
                if (document.head && !document.getElementById('toast-animations')) {
                    document.head.appendChild(style);
                    console.log('✓ Toast animations added to head after DOMContentLoaded');
                }
            });
        }
    }
}

// Add styles immediately if possible, otherwise defer
addToastStyles();
