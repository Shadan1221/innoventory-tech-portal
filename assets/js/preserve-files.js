document.addEventListener('DOMContentLoaded', function() {
    // Target any form that has multipart/form-data (forms handling file uploads)
    const forms = document.querySelectorAll('form[enctype="multipart/form-data"]');
    
    forms.forEach(form => {
        form.addEventListener('submit', async function(e) {
            // Only hijack the form if it contains actual file inputs natively to prevent breaking normal standard forms
            if (this.querySelectorAll('input[type="file"]').length === 0) return;
            
            e.preventDefault(); // Prevent standard page reload
            
            const submitBtn = this.querySelector('button[type="submit"]') || this.querySelector('input[type="submit"]');
            const originalText = submitBtn ? (submitBtn.innerHTML || submitBtn.value) : 'Submit';
            
            if (submitBtn) {
                if (submitBtn.tagName.toLowerCase() === 'button') {
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                } else {
                    submitBtn.value = 'Processing...';
                }
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.7';
            }

            try {
                const controller = new AbortController();
                const timeoutMs = 120000;
                const timeoutId = setTimeout(() => controller.abort(), timeoutMs);

                // Submit form to backend seamlessly
                const response = await fetch(this.action || window.location.href, {
                    method: 'POST',
                    body: new FormData(this),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal
                });
                clearTimeout(timeoutId);
                
                // If the backend returns a 302 Native Redirect (Success Path), follow it immediately
                if (response.redirected) {
                    window.location.href = response.url;
                    return;
                }

                // If no redirect, parse PHP generated HTML Response for Error Alerts
                const html = await response.text();
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                
                // Tech Portal uses .alert-danger for standard backend errors
                const errorAlert = doc.querySelector('.alert-danger');
                
                if (errorAlert) {
                    let existingAlert = document.querySelector('.alert-danger');
                    if (!existingAlert) {
                        existingAlert = document.createElement('div');
                        existingAlert.className = 'alert alert-danger';
                        existingAlert.style.cssText = 'background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;';
                        
                        // Insert gracefully at the top of the form or container
                        this.parentNode.insertBefore(existingAlert, this);
                    }
                    existingAlert.innerHTML = errorAlert.innerHTML;
                    
                    // Smoothly scroll back up to show the error
                    window.scrollTo({ top: existingAlert.offsetTop - 50, behavior: 'smooth' });
                } else if (doc.querySelector('form')) {
                    // Fallback: If no alert class triggered, but the form simply re-rendered natively without a redirect
                    // This is a safety measure in case there are inline errors instead of block alerts
                    document.open();
                    document.write(html);
                    document.close();
                } else {
                    // Critical unexpected failure
                    throw new Error("Invalid Server Response");
                }
            } catch (err) {
                let existingAlert = document.querySelector('.alert-danger');
                if (!existingAlert) {
                    existingAlert = document.createElement('div');
                    existingAlert.className = 'alert alert-danger';
                    existingAlert.style.cssText = 'background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;';
                    this.parentNode.insertBefore(existingAlert, this);
                }
                if (err && err.name === 'AbortError') {
                    existingAlert.innerHTML = 'The request timed out while processing uploads/email. Please try again. If this repeats, reduce file sizes and verify SMTP connectivity.';
                } else {
                    existingAlert.innerHTML = 'A network error occurred while submitting. Please try again.';
                }
                window.scrollTo({ top: existingAlert.offsetTop - 50, behavior: 'smooth' });
            } finally {
                // Restore button state
                if (submitBtn) {
                    if (submitBtn.tagName.toLowerCase() === 'button') {
                        submitBtn.innerHTML = originalText;
                    } else {
                        submitBtn.value = originalText;
                    }
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                }
            }
        });
    });
});
