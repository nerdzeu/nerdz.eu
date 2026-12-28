/*
 * The service worker of the push notifications (served by /push-sw.php, scope "/").
 * The API sends to the browser's subscription (a push device of the platform "web") the same
 * messages it sends to the apps: {title, body, type, username, profile | project, pid, ...}.
 * A notification is shown unless a NERDZ tab has the focus: there the counters already update.
 */
'use strict';

self.addEventListener('install', function() {
    self.skipWaiting();
});

self.addEventListener('activate', function(event) {
    event.waitUntil(self.clients.claim());
});

// the address of a user or a project, as the website writes it (Utils::getLink)
function link(name) {
    return encodeURIComponent(name || '').replace(/%20/g, '+');
}

// the message that got a reaction or the votes, in the page of its post: a comment, or the post;
// for the votes, the page shows who voted (N.votes)
function message(d) {
    return (/_votes$/.test(d.type) ? '?votes=' + (d.hcid ? 'c' + d.hcid : 'post') : '') + (d.hcid ? '#c' + d.hcid : '');
}

// the page of the notification, as the notification list opens it
function pageOf(d) {
    var comments = /_comment$/.test(d.type) ? '#last' : '';
    switch (d.type) {
        case 'pm':
        case 'pm_reaction':
            // the conversation with who wrote, or reacted
            return '/pm.php' + (d.username ? '?with=' + link(d.username) : '');
        case 'user_comment':
        case 'user_post':
        case 'user_mention':
            return '/' + link(d.profile) + '.' + (d.pid || '') + comments;
        case 'user_reaction':
        case 'user_votes':
            return '/' + link(d.profile) + '.' + (d.pid || '') + message(d);
        case 'project_reaction':
        case 'project_votes':
            return '/' + link(d.project) + ':' + (d.pid || '') + message(d);
        case 'project_comment':
        case 'project_post':
        case 'project_mention':
            return '/' + link(d.project) + ':' + (d.pid || '') + comments;
        case 'follower':
            return '/' + link(d.username) + '.';
        case 'project_follower':
        case 'project_member':
        case 'project_owner':
            return '/' + link(d.project) + ':';
    }
    return '/';
}

// notifications about the same post (or from the same PM sender) replace each other, as in the app
function tagOf(d) {
    if (d.pid) {
        return d.type + ':' + (d.profile || '') + (d.project || '') + ':' + d.pid + (d.hcid ? ':' + d.hcid : '');
    }
    return d.type === 'pm' ? 'pm:' + (d.username || '') : d.type + ':' + (d.username || '') + ':' + (d.project || '');
}

self.addEventListener('push', function(event) {
    var d;
    try {
        d = event.data ? event.data.json() : {};
    } catch (e) {
        d = {};
    }
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(windows) {
        if (windows.some(function(w) { return w.focused; })) {
            return;
        }
        return self.registration.showNotification(d.title || 'NERDZ', {
            body: d.body || '',
            tag: tagOf(d),
            renotify: true,
            icon: '/static/images/N.png',
            data: { url: pageOf(d) }
        });
    }));
});

self.addEventListener('notificationclick', function(event) {
    event.notification.close();
    var url = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({ type: 'window' }).then(function(windows) {
        // a NERDZ tab goes to the page, or a new one opens
        for (var i = 0; i < windows.length; i++) {
            if (new URL(windows[i].url).origin === self.location.origin && 'navigate' in windows[i]) {
                var w = windows[i];
                return w.navigate(url).then(function(c) {
                    return (c || w).focus();
                }).catch(function() {
                    return self.clients.openWindow(url);
                });
            }
        }
        return self.clients.openWindow(url);
    }));
});
