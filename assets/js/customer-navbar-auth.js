(function setupCustomerNavbarAuth() {
    var navAuth = document.querySelector('.nav-auth');
    if (!navAuth) {
        return;
    }

    var loginBtn = navAuth.querySelector('.btn-login');
    var registerBtn = navAuth.querySelector('.btn-register');
    var cartLink = navAuth.querySelector('.nav-cart');
    var startBtn = document.querySelector('.btn-start');

    if (!loginBtn || !registerBtn) {
        return;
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

    function appPath(path) {
        var basePath = resolveBasePath();
        return (basePath || '') + path;
    }

    function applyGuestNav() {
        loginBtn.textContent = 'Login';
        loginBtn.href = appPath('/pages/auth/Login.html');

        registerBtn.textContent = 'Register';
        registerBtn.href = appPath('/pages/auth/Registration.html');

        if (cartLink) {
            cartLink.style.display = 'none';
        }

        if (startBtn) {
            startBtn.href = appPath('/pages/auth/Registration.html');
        }
    }

    function applyCustomerNav() {
        loginBtn.textContent = 'My Account';
        loginBtn.href = appPath('/pages/customer/customer-account.html');

        registerBtn.textContent = 'Logout';
        registerBtn.href = appPath('/api/auth/logout.php');

        if (cartLink) {
            cartLink.style.display = 'inline-flex';
            cartLink.href = appPath('/pages/customer/view-cart.html');
        }

        if (startBtn) {
            startBtn.href = appPath('/pages/customer/customer-marketplace.html');
        }
    }

    function applyFarmerNav() {
        loginBtn.textContent = 'My Account';
        loginBtn.href = appPath('/pages/farmer/farmer-dashboard.html');

        registerBtn.textContent = 'Logout';
        registerBtn.href = appPath('/api/auth/logout.php');

        if (cartLink) {
            cartLink.style.display = 'none';
        }

        if (startBtn) {
            startBtn.href = appPath('/pages/farmer/farmer-dashboard.html');
        }
    }

    function applyAdminNav() {
        loginBtn.textContent = 'Admin Dashboard';
        loginBtn.href = appPath('/pages/admin/admin-dashboard.html');

        registerBtn.textContent = 'Logout';
        registerBtn.href = appPath('/api/auth/logout.php');

        if (cartLink) {
            cartLink.style.display = 'none';
        }

        if (startBtn) {
            startBtn.href = appPath('/pages/admin/admin-dashboard.html');
        }
    }

    function applyDriverNav() {
        loginBtn.textContent = 'My Account';
        loginBtn.href = appPath('/pages/driver/driver-dashboard.html');

        registerBtn.textContent = 'Logout';
        registerBtn.href = appPath('/api/auth/logout.php');

        if (cartLink) {
            cartLink.style.display = 'none';
        }

        if (startBtn) {
            startBtn.href = appPath('/pages/driver/driver-dashboard.html');
        }
    }

    applyGuestNav();

    fetch(appPath('/api/auth/session-status.php?_t=' + new Date().getTime()), {
        method: 'GET',
        credentials: 'same-origin'
    })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('Session request failed');
            }

            return response.json();
        })
        .then(function (data) {
            console.log('setupCustomerNavbarAuth session status data:', data);
            if (data && data.ok && data.is_authenticated === true && data.is_customer === true) {
                console.log('Applying customer navigation');
                applyCustomerNav();
                return;
            }

            if (data && data.ok && data.is_authenticated === true && data.is_farmer === true) {
                console.log('Applying farmer navigation');
                applyFarmerNav();
                return;
            }

            if (data && data.ok && data.is_authenticated === true && data.is_driver === true) {
                console.log('Applying driver navigation');
                applyDriverNav();
                return;
            }

            if (data && data.ok && data.is_authenticated === true && data.is_admin === true) {
                console.log('Applying admin navigation');
                applyAdminNav();
                return;
            }

            console.log('Applying guest navigation (not authenticated or role mismatch)');
            applyGuestNav();
        })
        .catch(function () {
            applyGuestNav();
        });
})();
