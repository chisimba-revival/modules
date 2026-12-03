// A navigation hint only. The app must obtain approval through its secret poll.
// Keep a visible link for browsers that require another tap to open an app.
const returnLink = document.getElementById('grass-return-app');
if (returnLink) window.location.assign(returnLink.href);
