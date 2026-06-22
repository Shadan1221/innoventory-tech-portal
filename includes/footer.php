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
    });
    </script>
</body>
</html>
