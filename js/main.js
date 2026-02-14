// js/main.js

// Configuration API
const API = {
    baseUrl: window.location.origin + '/collectif-website',
    
    // Membres
    async getMembers() {
        return this.request('/api/members.php');
    },
    
    async registerMember(data) {
        return this.request('/api/members.php', 'POST', data);
    },
    
    // Événements
    async getUpcomingEvents() {
        return this.request('/api/events.php?upcoming=1');
    },
    
    async getPastEvents() {
        return this.request('/api/events.php?past=1');
    },
    
    async getAllEvents() {
        return this.request('/api/events.php');
    },
    
    async getEvent(id) {
        return this.request(`/api/events.php?id=${id}`);
    },
    
    // Inscriptions
    async registerToEvent(eventId, data) {
        return this.request('/api/registrations.php', 'POST', { event_id: eventId, ...data });
    },
    
    async cancelRegistration(eventId) {
        return this.request(`/api/registrations.php?id=${eventId}`, 'DELETE');
    },
    
    // Authentification
    async login(email, password) {
        return this.request('/api/auth.php', 'POST', { action: 'login', email, password });
    },
    
    async logout() {
        return this.request('/api/auth.php', 'POST', { action: 'logout' });
    },
    
    async checkAuth() {
        return this.request('/api/auth.php', 'POST', { action: 'check' });
    },
    
    // Requête générique
    async request(endpoint, method = 'GET', data = null) {
        try {
            const options = {
                method: method,
                headers: {
                    'Content-Type': 'application/json'
                }
            };
            
            if (data) {
                options.body = JSON.stringify(data);
            }
            
            const response = await fetch(this.baseUrl + endpoint, options);
            return await response.json();
        } catch (error) {
            console.error('API Error:', error);
            return { error: 'Erreur de connexion' };
        }
    }
};

// Menu mobile
const hamburger = document.querySelector('.hamburger');
const navMenu = document.querySelector('.nav-menu');

if (hamburger) {
    hamburger.addEventListener('click', () => {
        hamburger.classList.toggle('active');
        navMenu.classList.toggle('active');
    });
    
    document.querySelectorAll('.nav-menu a').forEach(link => {
        link.addEventListener('click', () => {
            hamburger.classList.remove('active');
            navMenu.classList.remove('active');
        });
    });
}

// Gestionnaire de connexion
const loginForm = document.getElementById('login-form');
if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        
        const email = document.getElementById('email').value;
        const password = document.getElementById('password').value;
        
        const result = await API.login(email, password);
        
        if (result.success) {
            window.location.href = result.user.role === 'admin' 
                ? '/collectif-website/dashboard/admin.html' 
                : '/collectif-website/dashboard/membre.html';
        } else {
            alert(result.error || 'Erreur de connexion');
        }
    });
}

// Gestionnaire d'adhésion
const adhesionForm = document.getElementById('adhesion-form');
if (adhesionForm) {
    adhesionForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        
        const formData = new FormData(adhesionForm);
        const data = Object.fromEntries(formData);
        
        if (data.password !== data.confirm_password) {
            alert('Les mots de passe ne correspondent pas');
            return;
        }
        
        const result = await API.registerMember(data);
        
        if (result.success) {
            alert('Inscription réussie ! Votre demande sera traitée rapidement.');
            adhesionForm.reset();
        } else {
            alert(result.error || 'Erreur lors de l\'inscription');
        }
    });
}

// Chargement des événements sur la page d'accueil
document.addEventListener('DOMContentLoaded', async () => {
    // Événements à venir
    const upcomingContainer = document.getElementById('upcoming-events-container');
    if (upcomingContainer) {
        const events = await API.getUpcomingEvents();
        displayUpcomingEvents(events, upcomingContainer);
    }
    
    // Événements passés
    const pastContainer = document.getElementById('past-events-container');
    if (pastContainer) {
        const events = await API.getPastEvents();
        displayPastEvents(events, pastContainer);
    }
});

function displayUpcomingEvents(events, container) {
    if (!events || events.length === 0) {
        container.innerHTML = '<p class="text-center">Aucun événement à venir</p>';
        return;
    }
    
    container.innerHTML = events.slice(0, 3).map(event => `
        <div class="upcoming-item">
            <div class="event-date-badge">
                <span class="day">${new Date(event.date).getDate()}</span>
                <span class="month">${new Date(event.date).toLocaleString('fr', { month: 'short' })}</span>
            </div>
            <div class="event-details">
                <h3>${event.title}</h3>
                <p>${event.location}</p>
                <a href="evenements.html?id=${event.id}" class="btn-detail">Détails</a>
            </div>
        </div>
    `).join('');
}

function displayPastEvents(events, container) {
    if (!events || events.length === 0) {
        container.innerHTML = '<p class="text-center">Aucun événement passé</p>';
        return;
    }
    
    container.innerHTML = events.slice(0, 3).map(event => `
        <div class="event-card">
            <img src="${event.image || 'images/default-event.jpg'}" alt="${event.title}">
            <div class="event-info">
                <h3>${event.title}</h3>
                <div class="event-date">
                    <i class="fas fa-calendar"></i> ${new Date(event.date).toLocaleDateString('fr')}
                </div>
                <p>${event.location}</p>
                <a href="evenements.html?id=${event.id}" class="btn-more">Voir</a>
            </div>
        </div>
    `).join('');
}