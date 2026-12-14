
// SIDEBAR DROPDOWNS
document.querySelectorAll(".menu-toggle").forEach(button => {

    button.addEventListener("click", function () {

        const menuId = this.dataset.menu;
        const submenu = document.getElementById(menuId);

        submenu.classList.toggle("show");
        this.classList.toggle("open");

    });

});


// NOTIFICATION DROPDOWN
const notificationButton = document.getElementById("notificationButton");
const notificationPanel = document.getElementById("notificationPanel");

notificationButton.addEventListener("click", function (event) {

    event.stopPropagation();

    notificationPanel.classList.toggle("show");
    profilePanel.classList.remove("show");

});


// PROFILE DROPDOWN
const profileButton = document.getElementById("profileButton");
const profilePanel = document.getElementById("profilePanel");

profileButton.addEventListener("click", function (event) {

    event.stopPropagation();

    profilePanel.classList.toggle("show");
    notificationPanel.classList.remove("show");

});


// CLOSE DROPDOWNS WHEN CLICKING OUTSIDE
document.addEventListener("click", function (event) {

    if (!notificationPanel.contains(event.target) &&
        !notificationButton.contains(event.target)) {
        notificationPanel.classList.remove("show");
    }

    if (!profilePanel.contains(event.target) &&
        !profileButton.contains(event.target)) {
        profilePanel.classList.remove("show");
    }

});


// MOBILE SIDEBAR
const mobileMenu = document.getElementById("mobileMenu");
const sidebar = document.getElementById("sidebar");

mobileMenu.addEventListener("click", function () {

    sidebar.classList.toggle("mobile-open");

});