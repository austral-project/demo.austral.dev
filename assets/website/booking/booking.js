/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * booking
 * Booking form of a workshop: buttons for the seats, no more than those left in the session chosen, and the total. Without script, the
 * number of seats is a field and the price of a seat is shown.
 *
 * @return {void}
 */
export default function booking()
{
  const form = document.querySelector("[data-booking]");
  if (!form || form.dataset.isReady)
  {
    return;
  }
  form.dataset.isReady = "true";
  const seats = form.querySelector('input[type="number"]');
  const text = form.querySelector("[data-booking-seats]");
  const total = form.querySelector("[data-booking-total]");
  const label = form.querySelector("[data-booking-label]");
  // As the prices of the page: without decimals when it is a whole number
  const price = new Intl.NumberFormat(form.dataset.locale, { style: "currency", currency: "EUR", trailingZeroDisplay: "stripIfInteger" });

  const update = (change = 0) => {
    const left = Number(form.querySelector('input[type="radio"]:checked')?.dataset.left ?? 1);
    const count = Math.max(1, Math.min(left, (Number(seats.value) || 1) + change));
    seats.value = count;
    text.textContent = count > 1 ? text.dataset.many.replace("%count%", count) : text.dataset.one;
    total.textContent = price.format(count * Number(form.dataset.price));
  };

  seats.hidden = true;
  text.hidden = false;
  label.textContent = label.dataset.total;
  form.querySelectorAll(".stepper button").forEach((button) => {
    button.hidden = false;
    button.addEventListener("click", () => update(Number(button.value)));
  });
  form.querySelectorAll('input[type="radio"]').forEach((session) => session.addEventListener("change", () => update()));
  update();
}
