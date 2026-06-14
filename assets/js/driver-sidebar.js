/**
 * driver-sidebar.js
 * Fetches the logged-in driver's profile data and updates the sidebar
 * profile image, name, and location on every driver dashboard page.
 * Include this script at the bottom of every driver-*.html page.
 */
(function loadSidebarProfile() {
    var profileCacheKey = 'driverProfileCache';
    var candidates = [
        '../../api/driver/driver-account-data.php',
        '../api/driver/driver-account-data.php',
        'api/driver/driver-account-data.php',
        '/api/driver/driver-account-data.php'
    ];
    var pathSegments = window.location.pathname.split('/').filter(Boolean);
    if (pathSegments.length > 0 && pathSegments[0].indexOf('.') === -1) {
        candidates.push('/' + pathSegments[0] + '/api/driver/driver-account-data.php');
    }

    function fetchProfile(index) {
        if (index >= candidates.length) {
            return Promise.resolve(null);
        }

        var url = candidates[index];
        var connector = url.indexOf('?') !== -1 ? '&' : '?';
        return fetch(url + connector + '_t=' + new Date().getTime(), {
            method: 'GET',
            credentials: 'same-origin'
        })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('Request failed');
                }
                return res.json();
            })
            .catch(function () {
                return fetchProfile(index + 1);
            });
    }

    function resolveBasePath() {
        var path = window.location.pathname;
        if (path.endsWith('/')) {
            path = path.slice(0, -1);
        }
        
        var pagesIdx = path.indexOf('/pages/');
        if (pagesIdx !== -1) {
            return path.substring(0, pagesIdx);
        }
        
        var apiIdx = path.indexOf('/api/');
        if (apiIdx !== -1) {
            return path.substring(0, apiIdx);
        }
        
        var indexIdx = path.indexOf('/index.html');
        if (indexIdx !== -1) {
            return path.substring(0, indexIdx);
        }
        
        var parts = path.split('/').filter(Boolean);
        if (parts.length > 0) {
            var lastPart = parts[parts.length - 1];
            if (lastPart.indexOf('.') !== -1) {
                parts.pop();
            }
            return '/' + parts.join('/');
        }
        
        return '';
    }

    function normalizeProfileImage(url) {
        var raw = (url || '').toString().trim();
        var basePath = resolveBasePath();

        if (!raw) {
            return (basePath || '') + '/figma/images (5).jpg';
        }

        if (/^(https?:)?\/\//i.test(raw) || raw.indexOf('data:') === 0) {
            return raw;
        }

        raw = raw.replace(/\\/g, '/');
        if (raw.charAt(0) !== '/') {
            raw = '/' + raw.replace(/^\/+/, '');
        }

        if (basePath && raw.indexOf(basePath + '/') !== 0) {
            raw = basePath + raw;
        }

        return raw;
    }

    function getCachedProfile() {
        try {
            var raw = sessionStorage.getItem(profileCacheKey);
            if (!raw) {
                return null;
            }
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function setCachedProfile(profile) {
        try {
            sessionStorage.setItem(profileCacheKey, JSON.stringify(profile));
        } catch (e) {
            // Ignore storage write errors.
        }
    }

    function applyImageWithFallback(imgEl, desiredUrl) {
        if (!imgEl) {
            return;
        }

        var fallback = normalizeProfileImage('figma/images (5).jpg');
        var target = normalizeProfileImage(desiredUrl);

        if (!target) {
            imgEl.src = fallback;
            return;
        }

        imgEl.onerror = function () {
            imgEl.onerror = null;
            imgEl.src = fallback;
        };

        if (imgEl.src !== target) {
            imgEl.src = target;
        }
    }

    function applyProfileToSidebar(profile) {
        if (!profile) {
            return;
        }

        var sidebarImg = document.getElementById('sidebarProfileImage');
        var sidebarName = document.getElementById('sidebarProfileName');
        var sidebarLocation = document.getElementById('sidebarProfileLocation');

        applyImageWithFallback(sidebarImg, profile.profile_image);
        if (sidebarName && profile.full_name) sidebarName.textContent = profile.full_name;
        if (sidebarLocation && profile.location_text) sidebarLocation.textContent = profile.location_text;
    }

    applyProfileToSidebar(getCachedProfile());

    fetchProfile(0)
        .then(function (data) {
            if (!data || data.ok !== true) {
                // Not logged in or not a driver — redirect to login if not already there
                if (window.location.pathname.indexOf('Login.html') === -1) {
                    window.location.href = '../../pages/auth/Login.html?error=Please+login+as+driver';
                }
                return;
            }

            var locationParts = [];
            if (data.district) locationParts.push(data.district);
            if (data.division) locationParts.push(data.division);

            var profile = {
                profile_image: data.profile_image || '',
                full_name: data.full_name || '',
                location_text: (locationParts.length > 0 ? locationParts.join(', ') : 'Location not set')
            };

            applyProfileToSidebar(profile);
            setCachedProfile(profile);
        })
        .catch(function () {
            // Sidebar keeps default values if request fails
        });

    function setupMobileLayout() {
        var sidebar = document.querySelector('.sidebar');
        var dashboardPage = document.querySelector('.dashboard-page');
        if (!sidebar || !dashboardPage || document.querySelector('.mobile-header')) {
            return;
        }

        // Create backdrop
        var backdrop = document.createElement('div');
        backdrop.className = 'sidebar-backdrop';
        document.body.appendChild(backdrop);

        // Create mobile header
        var mobileHeader = document.createElement('header');
        mobileHeader.className = 'mobile-header';

        // Hamburger icon
        var hamburger = document.createElement('button');
        hamburger.className = 'hamburger-btn';
        hamburger.setAttribute('aria-label', 'Toggle Menu');
        hamburger.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>';

        // Title / Brand
        var brand = document.createElement('div');
        brand.className = 'mobile-brand';
        var pageTitle = (document.title || 'AgroMarket').split(' - ')[0];
        brand.innerHTML = '<span class="brand-logo">🌱</span> <span class="brand-text">' + pageTitle + '</span>';

        // Profile thumbnail image
        var profileImg = document.createElement('img');
        profileImg.className = 'mobile-profile-img';
        profileImg.src = '../../figma/images (5).jpg'; // fallback default

        var sidebarImg = document.getElementById('sidebarProfileImage');
        if (sidebarImg) {
            profileImg.src = sidebarImg.src;
            // MutationObserver to sync source
            var obs = new MutationObserver(function() {
                profileImg.src = sidebarImg.src;
            });
            obs.observe(sidebarImg, { attributes: true, attributeFilter: ['src'] });
        }

        mobileHeader.appendChild(hamburger);
        mobileHeader.appendChild(brand);
        mobileHeader.appendChild(profileImg);

        // Insert at start of dashboardPage
        dashboardPage.insertBefore(mobileHeader, dashboardPage.firstChild);

        function toggleSidebar() {
            var isOpen = sidebar.classList.contains('open');
            if (isOpen) {
                sidebar.classList.remove('open');
                backdrop.classList.remove('open');
            } else {
                sidebar.classList.add('open');
                backdrop.classList.add('open');
            }
        }

        hamburger.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleSidebar();
        });

        backdrop.addEventListener('click', toggleSidebar);

        // Close sidebar on menu-item click
        var items = sidebar.querySelectorAll('.menu-item');
        for (var i = 0; i < items.length; i++) {
            items[i].addEventListener('click', function() {
                if (sidebar.classList.contains('open')) {
                    toggleSidebar();
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupMobileLayout);
    } else {
        setupMobileLayout();
    }
})();
