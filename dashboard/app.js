document.addEventListener("DOMContentLoaded", () => {

    loadPage("dashboard.php")

    document.querySelectorAll(".sidebar a").forEach(link => {

        link.onclick = function () {

            document.querySelectorAll(".sidebar a").forEach(l => l.classList.remove("active"))
            this.classList.add("active")

            let page = this.dataset.page

            loadPage(page)

        }

    })

})

function loadPage(page) {

    fetch("pages/" + page)
        .then(res => res.text())
        .then(html => {

            document.getElementById("content").innerHTML = html

        })

}

document.getElementById("hamburger").onclick = () => {

    document.getElementById("sidebar").classList.toggle("show")

}