(function () {
  const locationData = {
    India: {
      code: '+91',
      states: {
        Gujarat: ['Ahmedabad', 'Surat', 'Nadiad', 'Vadodara'],
        Maharashtra: ['Mumbai', 'Pune']
      }
    }
  };

  let miniMap = null;
  let marker = null;

  function setCoordinates(lat, lng) {
    document.getElementById('latitude').value = lat.toFixed(8);
    document.getElementById('longitude').value = lng.toFixed(8);
    showGpsStatus('📍 Coordinates updated: ' + lat.toFixed(8) + ', ' + lng.toFixed(8), 'success');
  }

  function updatePinFromInputs() {
    const lat = parseFloat(document.getElementById('latitude').value);
    const lng = parseFloat(document.getElementById('longitude').value);
    if (!isNaN(lat) && !isNaN(lng) && marker && miniMap) {
      marker.setLatLng([lat, lng]);
      miniMap.panTo([lat, lng]);
    }
  }

  function showGpsStatus(text, type) {
    const box = document.getElementById('gpsStatusMsg');
    if (!box) return;
    box.style.display = 'block';
    box.textContent = text;
    if (type === 'success') {
      box.style.background = '#dcfce7';
      box.style.color = '#166534';
      box.style.border = '1px solid #bbf7d0';
    } else if (type === 'info') {
      box.style.background = '#e0f2fe';
      box.style.color = '#0369a1';
      box.style.border = '1px solid #bae6fd';
    } else {
      box.style.background = '#fee2e2';
      box.style.color = '#991b1b';
      box.style.border = '1px solid #fecaca';
    }
  }

  function setCountry() {
    const country = document.getElementById('country').value;
    const state = document.getElementById('state');
    const city = document.getElementById('city');

    state.innerHTML = '<option value="">Select State</option>';
    city.innerHTML = '<option value="">Select City</option>';

    if (!country || !locationData[country]) return;

    const cc = document.getElementById('country_code');
    if (cc) cc.value = locationData[country].code;

    Object.keys(locationData[country].states).forEach(function (s) {
      state.add(new Option(s, s));
    });
  }

  function setCity() {
    const country = document.getElementById('country').value;
    const state = document.getElementById('state').value;
    const city = document.getElementById('city');

    city.innerHTML = '<option value="">Select City</option>';
    if (!country || !state || !locationData[country] || !locationData[country].states[state]) return;

    locationData[country].states[state].forEach(function (c) {
      city.add(new Option(c, c));
    });
  }

  function getLocation() {
    const btn = document.getElementById('fetchGpsBtn');
    const origText = btn ? btn.innerHTML : '';

    if (!navigator.geolocation) {
      showGpsStatus('❌ Geolocation is not supported by your browser.', 'error');
      return;
    }

    if (btn) {
      btn.innerHTML = '📡 Fetching live GPS...';
      btn.disabled = true;
    }
    showGpsStatus('🛰️ Fetching live GPS coordinates...', 'info');

    navigator.geolocation.getCurrentPosition(
      function (pos) {
        if (btn) {
          btn.innerHTML = origText;
          btn.disabled = false;
        }

        const lat = pos.coords.latitude;
        const lon = pos.coords.longitude;
        const accuracy = pos.coords.accuracy ? Math.round(pos.coords.accuracy) : null;

        setCoordinates(lat, lon);
        if (marker && miniMap) {
          marker.setLatLng([lat, lon]);
          miniMap.setView([lat, lon], 16);
          marker.bindPopup('<b>🎯 Live Location Detected!</b><br>Accuracy: ±' + (accuracy || 10) + 'm').openPopup();
        }

        fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + lat + '&lon=' + lon)
          .then(function (res) { return res.json(); })
          .then(function (data) {
            const addr = data.address || {};
            const country = addr.country || 'India';
            const state = addr.state || '';
            const city = addr.city || addr.town || addr.village || '';

            if (locationData[country]) {
              document.getElementById('country').value = country;
              setCountry();
            }

            setTimeout(function () {
              const stateDropdown = document.getElementById('state');
              if (state && ![].slice.call(stateDropdown.options).some(function (o) { return o.value === state; })) {
                stateDropdown.add(new Option(state, state));
              }
              if (state) {
                stateDropdown.value = state;
                setCity();
              }

              setTimeout(function () {
                const cityDropdown = document.getElementById('city');
                const exists = [].slice.call(cityDropdown.options).some(function (o) { return o.value === city; });
                if (!exists && city !== '') {
                  cityDropdown.add(new Option(city, city));
                }
                if (city) cityDropdown.value = city;
              }, 300);
            }, 300);

            const cc = document.getElementById('country_code');
            if (cc) cc.value = '+91';

            showGpsStatus('✅ Live GPS location captured! (' + lat.toFixed(8) + ', ' + lon.toFixed(8) + (accuracy ? ', ±' + accuracy + 'm' : '') + ')', 'success');
          })
          .catch(function () {
            showGpsStatus('✅ Live GPS coordinates captured! (' + lat.toFixed(8) + ', ' + lon.toFixed(8) + ')', 'success');
          });
      },
      function () {
        if (btn) {
          btn.innerHTML = origText;
          btn.disabled = false;
        }
        showGpsStatus('❌ Allow location permission to fetch live GPS!', 'error');
      },
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
  }

  window.addEventListener('DOMContentLoaded', function () {
    const countrySel = document.getElementById('country');
    const stateSel = document.getElementById('state');
    if (countrySel) {
      Object.keys(locationData).forEach(function (c) {
        countrySel.add(new Option(c, c));
      });
      countrySel.addEventListener('change', setCountry);
    }
    if (stateSel) {
      stateSel.addEventListener('change', setCity);
    }

    document.querySelectorAll('.js-quick-hours').forEach(function (badge) {
      badge.addEventListener('click', function () {
        document.getElementById('open_time').value = badge.getAttribute('data-open');
        document.getElementById('close_time').value = badge.getAttribute('data-close');
      });
    });

    const useLocBtn = document.getElementById('useLocationBtn');
    if (useLocBtn) useLocBtn.addEventListener('click', getLocation);

    const fetchGpsBtn = document.getElementById('fetchGpsBtn');
    if (fetchGpsBtn) fetchGpsBtn.addEventListener('click', getLocation);

    const latIn = document.getElementById('latitude');
    const lngIn = document.getElementById('longitude');
    if (latIn) latIn.addEventListener('input', updatePinFromInputs);
    if (lngIn) lngIn.addEventListener('input', updatePinFromInputs);

    const backBtn = document.getElementById('backBtn');
    if (backBtn) backBtn.addEventListener('click', function () { history.back(); });

    if (typeof L !== 'undefined' && document.getElementById('miniMap')) {
      const defaultLat = 23.0225;
      const defaultLng = 72.5714;
      miniMap = L.map('miniMap').setView([defaultLat, defaultLng], 12);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap'
      }).addTo(miniMap);

      const pinIcon = L.divIcon({
        className: 'custom-pin',
        html: '<div style="background:#3b99ae;color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:16px;box-shadow:0 3px 8px rgba(0,0,0,0.3);border:2px solid #fff;">🏥</div>',
        iconSize: [32, 32],
        iconAnchor: [16, 16]
      });

      marker = L.marker([defaultLat, defaultLng], { icon: pinIcon, draggable: true }).addTo(miniMap);
      marker.bindPopup('<b>Hospital Location</b><br>Drag me or click the map!').openPopup();

      marker.on('dragend', function () {
        const pos = marker.getLatLng();
        setCoordinates(pos.lat, pos.lng);
      });
      miniMap.on('click', function (e) {
        marker.setLatLng(e.latlng);
        setCoordinates(e.latlng.lat, e.latlng.lng);
      });
    }
  });
})();
