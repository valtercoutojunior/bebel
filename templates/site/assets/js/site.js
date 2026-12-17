// Sistema de pesquisa de posts
$(document).ready(function () {
  var $resultadoPesquisa = $("#resultadoPesquisa");

  $("#termo").on("keyup input", function () {
    var termo = $(this).val().trim();

    if (termo.length < 2) {
      $resultadoPesquisa.hide().empty();
      return;
    }

    $.ajax({
      url: $("form[data-url-pesquisa]").attr("data-url-pesquisa"),
      type: "POST",
      data: {
        termo: termo,
      },
      headers: {
        "X-CSRF-TOKEN": $("form[data-url-pesquisa] input[name='_token']").val(),
      },
      success: function (data) {
        $resultadoPesquisa.html(data).show();
      },
      error: function () {
        $resultadoPesquisa.html('<div class="list-group"><div class="list-group-item text-danger">Não foi possível realizar a pesquisa no momento.</div></div>').show();
      }
    });
  });

  $(document).on("click", function (event) {
    if (!$(event.target).closest(".search-wrapper").length) {
      $resultadoPesquisa.hide().empty();
    }
  });
});

// Exibe/oculta o botão de voltar ao topo conforme o scroll da página
var zueBackToTop = document.getElementById("zueBackToTop");
window.addEventListener("scroll", function () {
  if (window.scrollY > 300) {
    zueBackToTop.classList.add("zue-show");
  } else {
    zueBackToTop.classList.remove("zue-show");
  }
});
zueBackToTop.addEventListener("click", function () {
  window.scrollTo({ top: 0, behavior: "smooth" });
});
