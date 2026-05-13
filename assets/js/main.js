(function () {
  "use strict";

  var phoneLinks = document.querySelectorAll("[data-phone-link]");
  var forms = document.querySelectorAll(".lead-form");
  var navToggle = document.querySelector(".nav-toggle");
  var nav = document.querySelector(".site-nav");
  var toast = document.querySelector(".toast");
  var cookieNotice = document.querySelector(".cookie-notice");
  var cookieButton = document.querySelector("[data-cookie-accept]");
  var moreServices = document.querySelector(".more-services");
  var moreButton = document.querySelector("[data-toggle-services]");
  var telegramButtons = document.querySelectorAll("[data-select-contact='telegram']");
  var currentUtms = readUtms();

  function qs(name) {
    return new URLSearchParams(window.location.search).get(name) || "";
  }

  function readUtms() {
    var names = ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"];
    var stored = {};
    try {
      stored = JSON.parse(localStorage.getItem("landing_utms") || "{}");
    } catch (error) {
      stored = {};
    }

    names.forEach(function (name) {
      var value = qs(name);
      if (value) {
        stored[name] = value.slice(0, 180);
      }
    });

    try {
      localStorage.setItem("landing_utms", JSON.stringify(stored));
    } catch (error) {
      return stored;
    }

    return stored;
  }

  function createToken() {
    var existing = getCookie("lead_csrf_token");
    if (existing && existing.length >= 24) {
      return existing;
    }

    var bytes = new Uint8Array(24);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(bytes);
    } else {
      for (var i = 0; i < bytes.length; i += 1) {
        bytes[i] = Math.floor(Math.random() * 256);
      }
    }

    var token = Array.from(bytes).map(function (byte) {
      return byte.toString(16).padStart(2, "0");
    }).join("");

    document.cookie = "lead_csrf_token=" + token + "; path=/; max-age=7200; SameSite=Lax";
    return token;
  }

  function getCookie(name) {
    return document.cookie.split(";").map(function (part) {
      return part.trim();
    }).reduce(function (value, part) {
      var pair = part.split("=");
      return pair[0] === name ? decodeURIComponent(pair.slice(1).join("=")) : value;
    }, "");
  }

  function formatPhone(value) {
    var digits = value.replace(/\D/g, "");
    if (digits[0] === "8") {
      digits = "7" + digits.slice(1);
    }
    if (digits[0] !== "7") {
      digits = "7" + digits;
    }
    digits = digits.slice(0, 11);

    var result = "+7";
    if (digits.length > 1) {
      result += " (" + digits.slice(1, 4);
    }
    if (digits.length >= 4) {
      result += ")";
    }
    if (digits.length > 4) {
      result += " " + digits.slice(4, 7);
    }
    if (digits.length > 7) {
      result += "-" + digits.slice(7, 9);
    }
    if (digits.length > 9) {
      result += "-" + digits.slice(9, 11);
    }
    return result;
  }

  function validatePhone(value) {
    var digits = value.replace(/\D/g, "");
    return /^7\d{10}$/.test(digits) || /^8\d{10}$/.test(digits);
  }

  function showToast(message) {
    if (!toast) {
      return;
    }
    toast.textContent = message;
    toast.classList.add("is-visible");
    window.setTimeout(function () {
      toast.classList.remove("is-visible");
    }, 4200);
  }

  function updateSubmitState(form) {
    var button = form.querySelector("[type='submit']");
    var consent = form.querySelector("[name='personal_data_consent']");
    var policy = form.querySelector("[name='privacy_policy_confirm']");
    if (!button || !consent || !policy) {
      return;
    }
    button.disabled = !(consent.checked && policy.checked);
  }

  function setError(field, message) {
    var wrapper = field.closest(".field") || field.parentElement;
    var error = wrapper ? wrapper.querySelector(".field-error") : null;
    field.classList.toggle("is-invalid", Boolean(message));
    field.setAttribute("aria-invalid", message ? "true" : "false");
    if (error) {
      error.textContent = message || "";
    }
  }

  function validateForm(form) {
    var valid = true;
    var requiredFields = form.querySelectorAll("[data-required]");

    requiredFields.forEach(function (field) {
      var value = field.value.trim();
      var message = "";

      if (!value) {
        message = "Заполните поле.";
      } else if (field.type === "tel" && !validatePhone(value)) {
        message = "Введите телефон в формате +7 (999) 123-45-67.";
      }

      setError(field, message);
      if (message) {
        valid = false;
      }
    });

    return valid;
  }

  function fillHiddenFields(form) {
    var tokenInput = form.querySelector("[name='csrf_token']");
    var pageInput = form.querySelector("[name='page']");
    if (tokenInput) {
      tokenInput.value = createToken();
    }
    if (pageInput) {
      pageInput.value = window.location.href;
    }
    Object.keys(currentUtms).forEach(function (key) {
      var input = form.querySelector("[name='" + key + "']");
      if (input) {
        input.value = currentUtms[key] || "";
      }
    });
  }

  function handleSubmit(event) {
    event.preventDefault();
    var form = event.currentTarget;
    var status = form.querySelector(".form-status");
    var button = form.querySelector("[type='submit']");

    fillHiddenFields(form);

    if (!validateForm(form)) {
      if (status) {
        status.textContent = "Проверьте выделенные поля.";
        status.className = "form-status is-error";
      }
      var invalid = form.querySelector(".is-invalid");
      if (invalid) {
        invalid.focus();
      }
      return;
    }

    if (button) {
      button.disabled = true;
      button.classList.add("is-loading");
    }
    if (status) {
      status.textContent = "Отправляем заявку...";
      status.className = "form-status";
    }

    fetch(form.action, {
      method: "POST",
      body: new FormData(form),
      headers: {
        "Accept": "application/json"
      }
    })
      .then(function (response) {
        return response.json().catch(function () {
          return { success: false, message: "Не удалось разобрать ответ сервера." };
        });
      })
      .then(function (data) {
        if (!data.success) {
          throw new Error(data.message || "Не удалось отправить заявку.");
        }

        form.reset();
        fillHiddenFields(form);
        updateSubmitState(form);
        if (status) {
          status.textContent = data.message || "Заявка отправлена. Мы свяжемся с вами.";
          status.className = "form-status is-success";
        }
        showToast("Заявка отправлена. Мы свяжемся с вами.");
      })
      .catch(function (error) {
        if (status) {
          status.textContent = error.message || "Заявка не отправилась. Позвоните по телефону.";
          status.className = "form-status is-error";
        }
      })
      .finally(function () {
        if (button) {
          button.classList.remove("is-loading");
          updateSubmitState(form);
        }
      });
  }

  function scrollAndSelectTelegram(event) {
    event.preventDefault();
    var target = document.querySelector("#lead-final");
    if (!target) {
      return;
    }
    target.scrollIntoView({ behavior: "smooth", block: "start" });
    window.setTimeout(function () {
      var select = target.querySelector("[name='contact_method']");
      if (select) {
        select.value = "Telegram";
      }
      var phone = target.querySelector("[name='phone']");
      if (phone) {
        phone.focus();
      }
    }, 420);
  }

  phoneLinks.forEach(function (link) {
    link.addEventListener("click", function () {
      if (window.ym) {
        window.ym("reachGoal", "phone_click");
      }
    });
  });

  forms.forEach(function (form) {
    fillHiddenFields(form);
    updateSubmitState(form);
    form.addEventListener("submit", handleSubmit);

    form.querySelectorAll("[name='personal_data_consent'], [name='privacy_policy_confirm']").forEach(function (checkbox) {
      checkbox.addEventListener("change", function () {
        updateSubmitState(form);
      });
    });

    form.querySelectorAll("input[type='tel']").forEach(function (field) {
      field.addEventListener("input", function () {
        field.value = formatPhone(field.value);
      });
      field.addEventListener("blur", function () {
        if (field.value.trim()) {
          setError(field, validatePhone(field.value) ? "" : "Введите телефон в формате +7 (999) 123-45-67.");
        }
      });
    });

    form.querySelectorAll("[data-required]").forEach(function (field) {
      field.addEventListener("blur", function () {
        if (!field.value.trim()) {
          setError(field, "Заполните поле.");
        } else if (field.type !== "tel") {
          setError(field, "");
        }
      });
    });
  });

  if (navToggle && nav) {
    navToggle.addEventListener("click", function () {
      var isOpen = nav.classList.toggle("is-open");
      navToggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
      document.body.classList.toggle("menu-open", isOpen);
    });

    nav.querySelectorAll("a").forEach(function (link) {
      link.addEventListener("click", function () {
        nav.classList.remove("is-open");
        navToggle.setAttribute("aria-expanded", "false");
        document.body.classList.remove("menu-open");
      });
    });
  }

  if (moreButton && moreServices) {
    moreButton.addEventListener("click", function () {
      var isOpen = moreServices.classList.toggle("is-open");
      moreButton.setAttribute("aria-expanded", isOpen ? "true" : "false");
      moreButton.textContent = isOpen ? "Скрыть дополнительные услуги" : "Показать все услуги";
    });
  }

  telegramButtons.forEach(function (button) {
    button.addEventListener("click", scrollAndSelectTelegram);
  });

  if (cookieNotice && cookieButton) {
    var accepted = localStorage.getItem("technical_cookie_notice_accepted");
    if (!accepted) {
      cookieNotice.classList.add("is-visible");
    }
    cookieButton.addEventListener("click", function () {
      localStorage.setItem("technical_cookie_notice_accepted", "1");
      cookieNotice.classList.remove("is-visible");
    });
  }

  if ("IntersectionObserver" in window) {
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });

    document.querySelectorAll(".reveal").forEach(function (element) {
      observer.observe(element);
    });
  } else {
    document.querySelectorAll(".reveal").forEach(function (element) {
      element.classList.add("is-visible");
    });
  }
})();
