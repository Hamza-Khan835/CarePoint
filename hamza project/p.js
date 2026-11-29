const API_URL = "p.php";

const bookingForm = document.getElementById("booking-form");
const doctorSelect = document.getElementById("booking-doctor");
const bookingDate = document.getElementById("booking-date");
const slotList = document.getElementById("slot-list");
const selectedSlot = document.getElementById("selected-slot");
const bookingMessage = document.getElementById("booking-message");

function showMessage(element, message, isSuccess) {
  element.textContent = message;
  element.classList.toggle("success", Boolean(isSuccess));
}

function getApiErrorMessage(error) {
  if (window.location.protocol === "file:") {
    return "PHP cannot run when p.html is opened directly. Start Apache in XAMPP, put this folder inside htdocs, then open http://localhost/hamza%20project/p.html.";
  }

  if (error instanceof TypeError || error.message.includes("Unexpected token")) {
    return "Cannot reach p.php. Start Apache with PHP enabled and open this page through http://localhost, not by opening the file directly.";
  }

  return error.message;
}

async function requestApi(url, options) {
  const response = await fetch(url, options);
  const result = await response.json();

  if (!response.ok) {
    throw new Error(result.error || "Something went wrong. Please try again.");
  }

  return result;
}

function createTableRow(values) {
  const row = document.createElement("tr");
  values.forEach((value) => {
    const cell = document.createElement("td");
    cell.textContent = value;
    row.appendChild(cell);
  });
  return row;
}

function setEmptyRow(tableBody, columnCount, message) {
  const row = document.createElement("tr");
  const cell = document.createElement("td");
  cell.colSpan = columnCount;
  cell.className = "empty-cell";
  cell.textContent = message;
  row.appendChild(cell);
  tableBody.replaceChildren(row);
}

async function loadDoctors() {
  const data = await requestApi(`${API_URL}?action=doctors`);
  const doctorList = document.getElementById("doctor-list");
  const scheduleSelect = document.getElementById("schedule-doctor");

  doctorList.replaceChildren();

  data.doctors.forEach((doctor) => {
    const card = document.createElement("article");
    card.className = "doctor-card";

    const top = document.createElement("div");
    top.className = "doctor-top";
    const avatar = document.createElement("div");
    avatar.className = "doctor-avatar";
    avatar.setAttribute("aria-hidden", "true");
    avatar.textContent = doctor.initials;

    const details = document.createElement("div");
    const name = document.createElement("h3");
    name.textContent = doctor.name;
    const specialty = document.createElement("p");
    specialty.className = "doctor-specialty";
    specialty.textContent = doctor.specialty;
    details.append(name, specialty);
    top.append(avatar, details);

    const description = document.createElement("p");
    description.className = "doctor-description";
    description.textContent = doctor.description;
    const link = document.createElement("a");
    link.className = "doctor-link";
    link.href = "#book";
    link.textContent = "Book with this doctor →";
    link.addEventListener("click", () => {
      doctorSelect.value = doctor.id;
      loadSlots();
    });

    card.append(top, description, link);
    doctorList.appendChild(card);

    [doctorSelect, scheduleSelect].forEach((select) => {
      const option = document.createElement("option");
      option.value = doctor.id;
      option.textContent = `${doctor.name} — ${doctor.specialty}`;
      select.appendChild(option);
    });
  });
}

async function loadSlots() {
  const doctorId = doctorSelect.value;
  const date = bookingDate.value;
  selectedSlot.value = "";

  if (!doctorId || !date) {
    slotList.textContent = "Select a doctor and date first.";
    return;
  }

  slotList.textContent = "Loading available times…";
  try {
    const query = new URLSearchParams({ action: "slots", doctor_id: doctorId, date });
    const data = await requestApi(`${API_URL}?${query.toString()}`);
    slotList.replaceChildren();

    data.slots.forEach((slot) => {
      const button = document.createElement("button");
      button.type = "button";
      button.className = "slot-button";
      button.textContent = slot.time;
      button.disabled = slot.booked;
      button.setAttribute("aria-pressed", "false");

      button.addEventListener("click", () => {
        slotList.querySelectorAll(".slot-button").forEach((item) => {
          item.classList.remove("selected");
          item.setAttribute("aria-pressed", "false");
        });
        button.classList.add("selected");
        button.setAttribute("aria-pressed", "true");
        selectedSlot.value = slot.time;
        showMessage(bookingMessage, "", false);
      });

      slotList.appendChild(button);
    });
  } catch (error) {
    slotList.textContent = getApiErrorMessage(error);
  }
}

bookingForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!selectedSlot.value) {
    showMessage(bookingMessage, "Please choose an available time slot.", false);
    return;
  }

  const formData = new FormData(bookingForm);
  const appointment = Object.fromEntries(formData.entries());
  showMessage(bookingMessage, "Booking your appointment…", false);

  try {
    const result = await requestApi(API_URL, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(appointment)
    });
    showMessage(bookingMessage, result.message, true);
    document.getElementById("history-phone").value = appointment.patient_phone;
    await loadSlots();
    await loadHistory(appointment.patient_phone);
  } catch (error) {
    showMessage(bookingMessage, getApiErrorMessage(error), false);
    await loadSlots();
  }
});

async function loadHistory(phone) {
  const results = document.getElementById("history-results");
  const message = document.getElementById("history-message");
  results.textContent = "";
  showMessage(message, "Looking up appointments…", false);

  try {
    const query = new URLSearchParams({ action: "history", phone });
    const data = await requestApi(`${API_URL}?${query.toString()}`);
    showMessage(message, "", false);

    if (data.appointments.length === 0) {
      setEmptyRow(results, 4, "No appointments found for this phone number.");
      return;
    }

    data.appointments.forEach((appointment) => {
      results.appendChild(createTableRow([
        appointment.date,
        appointment.time,
        appointment.doctor_name,
        appointment.patient_name
      ]));
    });
  } catch (error) {
    showMessage(message, getApiErrorMessage(error), false);
    setEmptyRow(results, 4, "Could not load appointment history.");
  }
}

document.getElementById("history-form").addEventListener("submit", (event) => {
  event.preventDefault();
  loadHistory(document.getElementById("history-phone").value.trim());
});

document.getElementById("schedule-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const doctorId = document.getElementById("schedule-doctor").value;
  const date = document.getElementById("schedule-date").value;
  const results = document.getElementById("schedule-results");
  const message = document.getElementById("schedule-message");
  showMessage(message, "Loading doctor schedule…", false);

  try {
    const query = new URLSearchParams({ action: "schedule", doctor_id: doctorId, date });
    const data = await requestApi(`${API_URL}?${query.toString()}`);
    showMessage(message, "", false);

    if (data.appointments.length === 0) {
      setEmptyRow(results, 3, "No appointments are booked for this doctor on this date.");
      return;
    }

    results.replaceChildren();
    data.appointments.forEach((appointment) => {
      results.appendChild(createTableRow([
        appointment.time,
        appointment.patient_name,
        appointment.patient_phone
      ]));
    });
  } catch (error) {
    showMessage(message, getApiErrorMessage(error), false);
    setEmptyRow(results, 3, "Could not load the doctor schedule.");
  }
});

function setDateLimits() {
  const today = new Date();
  const localToday = new Date(today.getTime() - today.getTimezoneOffset() * 60000)
    .toISOString()
    .slice(0, 10);
  bookingDate.min = localToday;
  document.getElementById("schedule-date").min = localToday;
  bookingDate.value = localToday;
  document.getElementById("schedule-date").value = localToday;
}

doctorSelect.addEventListener("change", loadSlots);
bookingDate.addEventListener("change", loadSlots);
setDateLimits();
loadDoctors().catch((error) => {
  const message = getApiErrorMessage(error);
  document.getElementById("doctor-list").textContent = message;
  showMessage(bookingMessage, message, false);
});