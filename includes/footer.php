            </main>
        </div> <!-- end main-content -->
    </div> <!-- end layout-wrapper -->
    <script src="<?php echo asset('assets/js/preserve-files.js'); ?>"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Handle multi-suggest datalist inputs (comma-separated values)
        const multiInputs = document.querySelectorAll('.multi-suggest-input');
        multiInputs.forEach(input => {
            const listId = input.getAttribute('list');
            if (!listId) return;
            const datalist = document.getElementById(listId);
            if (!datalist) return;
            
            let originalSuggestions = [];
            try {
                originalSuggestions = JSON.parse(datalist.getAttribute('data-original-suggestions') || '[]');
            } catch (e) {
                console.error('Failed to parse suggestions', e);
            }
            
            // Initial population
            datalist.innerHTML = '';
            originalSuggestions.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s;
                datalist.appendChild(opt);
            });
            
            let lastPrefix = '';
            
            input.addEventListener('input', function() {
                const val = input.value;
                const lastCommaIndex = val.lastIndexOf(',');
                
                let prefix = '';
                if (lastCommaIndex !== -1) {
                    prefix = val.substring(0, lastCommaIndex + 1);
                    // Include any whitespace after comma
                    const suffixMatch = val.substring(lastCommaIndex + 1).match(/^\s*/);
                    if (suffixMatch) prefix += suffixMatch[0];
                }
                
                // Only rebuild if the prefix changed (e.g. user added a new comma/value)
                if (prefix !== lastPrefix) {
                    lastPrefix = prefix;
                    datalist.innerHTML = '';
                    originalSuggestions.forEach(s => {
                        const opt = document.createElement('option');
                        opt.value = prefix + s;
                        datalist.appendChild(opt);
                    });
                }
            });
        });

        // Global negative number prevention for all number inputs
        document.querySelectorAll('input[type="number"]').forEach(input => {
            if (!input.hasAttribute('min')) {
                input.setAttribute('min', '0');
            }
        });

        document.body.addEventListener('keydown', function(e) {
            if (e.target.matches('input[type="number"]')) {
                if (e.key === '-') {
                    e.preventDefault();
                }
            }
        });

        document.body.addEventListener('input', function(e) {
            if (e.target.matches('input[type="number"]')) {
                if (!e.target.hasAttribute('min')) {
                    e.target.setAttribute('min', '0');
                }
                const val = parseFloat(e.target.value);
                if (!isNaN(val) && val < 0) {
                    e.target.value = 0;
                    e.target.setCustomValidity('Value cannot be less than 0.');
                    e.target.reportValidity();
                } else {
                    e.target.setCustomValidity('');
                }
            }
        });

        document.body.addEventListener('change', function(e) {
            if (e.target.matches('input[type="number"]')) {
                const val = parseFloat(e.target.value);
                if (!isNaN(val) && val < 0) {
                    e.target.value = 0;
                }
            }
        });
    });
    </script>
</body>
</html>
