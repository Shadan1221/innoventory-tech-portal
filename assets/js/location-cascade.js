let localLocationData = null;

async function fetchLocalFallback() {
    if (localLocationData) return localLocationData;
    try {
        const response = await fetch('assets/js/locations-india.json');
        localLocationData = await response.json();
        return localLocationData;
    } catch (e) {
        console.error('Local fallback failed:', e);
        return null;
    }
}

async function loadStates(countrySelect, stateSelect, citySelect) {
    const country = countrySelect.value;
    stateSelect.innerHTML = '<option value="">Loading...</option>';
    stateSelect.disabled = true;
    citySelect.innerHTML = '<option value="">Select City</option>';
    citySelect.disabled = true;

    if (!country) return;

    try {
        const res = await fetch('https://countriesnow.space/api/v0.1/countries/states', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ country })
        });
        if (!res.ok) throw new Error('API unstable');
        const data = await res.json();
        stateSelect.innerHTML = '<option value="">Select State</option>';
        if (data.data && data.data.states) {
            data.data.states.forEach(s => {
                const option = document.createElement('option');
                option.value = s.name;
                option.textContent = s.name;
                stateSelect.appendChild(option);
            });
        }
        stateSelect.disabled = false;
    } catch (error) {
        console.warn('API error, attempting local fallback for:', country);
        if (country.toLowerCase() === 'india') {
            const localData = await fetchLocalFallback();
            if (localData && localData.states) {
                stateSelect.innerHTML = '<option value="">Select State (Local)</option>';
                localData.states.forEach(s => {
                    const option = document.createElement('option');
                    option.value = s.name;
                    option.textContent = s.name;
                    stateSelect.appendChild(option);
                });
                stateSelect.disabled = false;
            } else {
                stateSelect.innerHTML = '<option value="">Error loading</option>';
            }
        } else {
            stateSelect.innerHTML = '<option value="">Error loading API</option>';
        }
    }
}

async function loadCities(countrySelect, stateSelect, citySelect) {
    const country = countrySelect.value;
    const state = stateSelect.value;
    citySelect.innerHTML = '<option value="">Loading...</option>';
    citySelect.disabled = true;

    if (!state) return;

    try {
        const res = await fetch('https://countriesnow.space/api/v0.1/countries/state/cities', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ country, state })
        });
        if (!res.ok) throw new Error('API unstable');
        const data = await res.json();
        citySelect.innerHTML = '<option value="">Select City</option>';
        if (data.data) {
            data.data.forEach(c => {
                const option = document.createElement('option');
                option.value = c;
                option.textContent = c;
                citySelect.appendChild(option);
            });
        }
        citySelect.disabled = false;
    } catch (error) {
        console.warn('API error, attempting local fallback for city:', state);
        if (country.toLowerCase() === 'india') {
            const localData = await fetchLocalFallback();
            const stateData = localData.states.find(s => s.name === state);
            if (stateData && stateData.cities) {
                citySelect.innerHTML = '<option value="">Select City (Local)</option>';
                stateData.cities.forEach(c => {
                    const option = document.createElement('option');
                    option.value = c;
                    option.textContent = c;
                    citySelect.appendChild(option);
                });
                citySelect.disabled = false;
            } else {
                citySelect.innerHTML = '<option value="">Error loading</option>';
            }
        } else {
            citySelect.innerHTML = '<option value="">Error loading API</option>';
        }
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    const countrySelect = document.querySelector('.country-select');
    const stateSelect = document.querySelector('.state-select');
    const citySelect = document.querySelector('.city-select');

    if (countrySelect && stateSelect && citySelect) {
        countrySelect.addEventListener('change', () => loadStates(countrySelect, stateSelect, citySelect));
        stateSelect.addEventListener('change', () => loadCities(countrySelect, stateSelect, citySelect));

        if (countrySelect.value) {
            const savedState = stateSelect.getAttribute('data-selected');
            const savedCity = citySelect.getAttribute('data-selected');

            await loadStates(countrySelect, stateSelect, citySelect);
            if (savedState) {
                stateSelect.value = savedState;
                await loadCities(countrySelect, stateSelect, citySelect);
                if (savedCity) {
                    citySelect.value = savedCity;
                }
            }
        }
    }
});
