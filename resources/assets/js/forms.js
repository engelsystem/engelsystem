import Choices from 'choices.js';
import { formatDay, formatTime } from './date';
import { ready } from './ready';

/**
 * Sets all checkboxes to the wanted state
 */
ready(() => {
  document.querySelectorAll('button.checkbox-selection').forEach((buttonElement) => {
    buttonElement.addEventListener('click', () => {
      document.querySelectorAll(`#${buttonElement.dataset.id} input[type="checkbox"]`).forEach((checkboxElement) => {
        /**
         * @type {boolean|int[]}
         */
        const value = JSON.parse(buttonElement.dataset.value);
        if (typeof value === 'boolean') {
          checkboxElement.checked = value;
        } else {
          checkboxElement.checked = value.includes(Number(checkboxElement.value));
        }
      });
    });
  });
});

ready(() => {
  /**
   * @param {HTMLElement} element
   */
  const triggerChange = (element) => {
    const changeEvent = new Event('change');
    element.dispatchEvent(changeEvent);
  };

  /**
   * Sets a select value and triggers a change.
   * If the select has a Choices.js instances, it uses this instead to set the value.
   *
   * @param {HTMLSelectElement} element
   * @param {*} value
   */
  const setSelectValue = (element, value) => {
    if (element.choices) {
      element.choices.setChoiceByValue(value);
    }

    element.value = value;
    triggerChange(element);
  };

  /**
   * Sets the values of the input fields with the IDs to from/to:
   * - date portion of from → start_day
   * - time portion of from → start_time
   * - date portion of to → end_day
   * - time portion of to → end_time
   *
   * @param {Date} from
   * @param {Date} to
   */
  const setInput = (from, to) => {
    const fromDay = document.getElementById('start_day');
    const fromTime = document.getElementById('start_time');
    const toDay = document.getElementById('end_day');
    const toTime = document.getElementById('end_time');

    if (!fromDay || !fromTime || !toDay || !toTime) {
      console.warn('cannot set input date because of missing field');
      return;
    }

    setSelectValue(fromDay, formatDay(from));
    fromTime.value = formatTime(from);

    setSelectValue(toDay, formatDay(to));
    toTime.value = formatTime(to);
  };

  /**
   * @param {MouseEvent} event
   */
  const onClickDate = (event) => {
    const days = Number(event.currentTarget.dataset.days);

    const from = new Date();
    from.setHours(0, 0, 0, 0);

    // add days, Date handles the overflow
    from.setDate(from.getDate() + days);

    const to = new Date(from);
    to.setHours(23, 59);

    setInput(from, to);
  };

  /**
   * @param {MouseEvent} event
   */
  const onClickTime = (event) => {
    const hours = Number(event.currentTarget.dataset.hours);

    const from = new Date();
    const to = new Date(from);

    // add hours, Date handles the overflow
    to.setHours(to.getHours() + hours);

    if (to < from) {
      setInput(to, from);
    } else {
      setInput(from, to);
    }
  };

  document.querySelectorAll('.set-date').forEach((element) => {
    element.addEventListener('click', onClickDate);
  });
  document.querySelectorAll('.set-time').forEach((element) => {
    element.addEventListener('click', onClickTime);
  });
});

ready(() => {
  /**
   * Disable every submit button after clicking (to prevent double-clicking)
   */
  document.querySelectorAll('form').forEach((formElement) => {
    formElement.addEventListener('submit', () => {
      document.querySelectorAll('input[type="submit"],button[type="submit"]').forEach((element) => {
        element.readOnly = true;
        element.classList.add('disabled');
      });
    });
    formElement.addEventListener('reset', () => {
      document.querySelectorAll('input[type="submit"],button[type="submit"]').forEach((element) => {
        element.readOnly = false;
        element.classList.remove('disabled');
      });
    });
  });
});

/**
 * {@link https://developer.mozilla.org/en-US/docs/Web/HTML/Attributes/disabled#overview}
 */
const DISABLE_ELEMENTS = [
  'button',
  'command',
  'fieldset',
  'input',
  'keygen',
  'optgroup',
  'option',
  'select',
  'textarea',
];
ready(() => {
  // get all input-radio's and add for each an onChange event listener
  document.querySelectorAll('input[type="radio"]').forEach((radioElement) => {
    // build selector and get all corresponding elements for this input-radio
    const selector = DISABLE_ELEMENTS.map(
      (tagName) => `${tagName}[data-radio-name="${radioElement.name}"][data-radio-value]`,
    ).join(',');
    const elements = Array.from(document.querySelectorAll(selector));

    // set all states one time on init for each of the corresponding elements
    elements.forEach((element) => {
      // each radio button updates only his elements
      if (element.dataset.radioValue === radioElement.value) {
        element.disabled = !radioElement.checked;
      }
    });

    // add an onChange event listener that update the disabled state for all corresponding elements
    radioElement.addEventListener('change', () => {
      elements.forEach((element) => {
        element.disabled = element.dataset.radioValue !== radioElement.value;
      });
    });
  });
});

ready(() => {
  const addClickHandler = (selector, onClick) => {
    document.querySelectorAll(selector).forEach((element) => {
      const inputElement = document.getElementById(element.dataset.inputId);

      if (!inputElement || !inputElement.stepUp || !inputElement.stepDown) return;

      if (inputElement.disabled || inputElement.readOnly) {
        // The input element is disabled or read-only → disable the +/- button as well.
        // Note that changing the "disabled" or "readonly" attributes during runtime is not yet supported.
        element.setAttribute('disabled', 'disabled');
        return;
      }

      element.addEventListener('click', () => onClick(inputElement));
    });
  };

  addClickHandler('.spinner-up', (inputElement) => {
    inputElement.stepUp();
  });

  addClickHandler('.spinner-down', (inputElement) => {
    inputElement.stepDown();
  });
});

/**
 * Button to set current time in time input fields.
 */
ready(() => {
  document.querySelectorAll('.input-group.time').forEach((element) => {
    const button = element.querySelector('button');
    if (!button) return;

    button.addEventListener('click', () => {
      const now = new Date();
      const input = element.querySelector('input');
      if (!input) return;

      input.value = formatTime(now);
      const daySelector = document.getElementById(input.id.replace('time', 'day'));
      if (!daySelector) return;

      const dayElements = daySelector.querySelectorAll('option');
      const yyyyMMDD = formatDay(now);
      dayElements.forEach((dayElement) => {
        if (dayElement.value === yyyyMMDD) {
          daySelector.value = dayElement.value;
        }
      });
    });
  });
});

/**
 * Sync tag selects and the hidden comma separated backing input
 */
ready(() => {
  document.querySelectorAll('select[data-tags-input]').forEach((element) => {
    const input = element.form?.querySelector(`input[type="hidden"][name="${element.dataset.tagsInput}"]`);
    if (!input) {
      return;
    }

    element.addEventListener('change', () => {
      input.value = [...element.selectedOptions].map((option) => option.value).join(', ');
    });
  });
});

/**
 * Init select dropdown choices
 */
ready(() => {
  const applyColor = (element, data, isItem) => {
    const color = data.customProperties?.color;
    if (!color) {
      return element;
    }

    element.classList.add('choices__item--colored');
    element.style.setProperty('--es-choices-item-color', color);
    if (isItem) {
      element.classList.add(data.customProperties.light ? 'text-dark' : 'text-light');
    }

    return element;
  };

  document.querySelectorAll('select').forEach((element) => {
    const addChoices = element.dataset.choicesAdd !== undefined;
    const addItemText = element.dataset.choicesAddText;

    element.choices = new Choices(element, {
      allowHTML: false,
      shouldSort: false,
      shouldSortItems: false,
      removeItemButton: element.multiple,
      addChoices: addChoices,
      duplicateItemsAllowed: false,
      ...(addItemText ? { addItemText: (value) => addItemText.replace('{value}', value) } : {}),
      classNames: {
        containerInner: ['choices__inner', 'form-control'],
      },
      callbackOnCreateTemplates: () => ({
        item(...args) {
          return applyColor(Choices.defaults.templates.item.call(this, ...args), args[1], true);
        },
        choice(...args) {
          return applyColor(Choices.defaults.templates.choice.call(this, ...args), args[1], false);
        },
      }),
      fuseOptions: {
        distance: 0,
        ignoreLocation: true,
        includeScore: true,
        threshold: 0,
      },
      itemSelectText: '',
      // do not use Number.MAX_SAFE_INTEGER here, because otherwise the script gets stuck
      searchResultLimit: 9999,
    });

    if (addChoices) {
      // Clicking the "Press Enter to add" notice adds the entry like pressing Enter does
      element.choices.dropdown.element.addEventListener('mousedown', (event) => {
        if (!event.target.closest('.add-choice')) {
          return;
        }

        // Fake an Enter-Event in the way Choices.js recognizes
        const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        Object.defineProperty(enter, 'keyCode', { value: 13 });
        element.choices.input.element.dispatchEvent(enter);
      });
    }
  });
});

/**
 * Init Bootstrap Popover
 */
ready(() => {
  // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
  document.querySelectorAll('[data-bs-toggle="popover"]').forEach((element) => new bootstrap.Popover(element));
});

/**
 * Remove links from popover buttons
 */
ready(() => {
  // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
  document.querySelectorAll('[data-js-link-remove="true"]').forEach((element) => (element.href = '#'));
});

/**
 * Init Bootstrap Tooltips
 */
ready(() => {
  // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => new bootstrap.Tooltip(element));
});

/**
 * Init Bootstrap Modals
 */
ready(() => {
  // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
  document.querySelectorAll('.modal').forEach((element) => new bootstrap.Modal(element));
});

/**
 * Show confirmation modal before submitting form
 *
 * Uses the buttons data attributes to show in the modal:
 * - data-confirm_title: Optional title of the modal
 * - data-confirm_submit: Body of the modal
 *
 * The class, title and content of the requesting button gets copied for confirmation
 *
 */
const confirmationModal = (element) => {
  let modalOpen = false;
  const oldType = element.type;
  if (element.type !== 'submit') {
    return;
  }

  element.type = 'button';
  element.addEventListener('click', (event) => {
    if (modalOpen) {
      return;
    }
    event.preventDefault();

    document.getElementById('confirmation-modal')?.remove();
    document.body.insertAdjacentHTML(
      'beforeend',
      `
        <div class="modal" tabindex="-1" id="confirmation-modal">
          <div class="modal-dialog">
            <div class="modal-content ${document.body.dataset.theme_type === 'light' ? 'bg-white' : 'bg-dark'}">
              <div class="modal-header">
                <h5 class="modal-title">${element.dataset.confirm_submit_title ?? ''}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body${element.dataset.confirm_submit_text ? '' : ' d-none'}">
                <p>${element.dataset.confirm_submit_text ?? ''}</p>
              </div>
              <div class="modal-footer">
                <button type="button" class="${element.className}"
                  autofocus
                  title="${element.title}" data-submit="">
                  ${element.dataset.confirm_button_text ?? element.innerHTML}
                </button>
              </div>
            </div>
          </div>
        </div>
      `,
    );

    const modal = document.getElementById('confirmation-modal');
    const bootstrapModal = new bootstrap.Modal(modal);
    modal.addEventListener('hide.bs.modal', () => {
      modalOpen = false;
    });

    const modalSubmitButton = modal.querySelector('[data-submit]');
    modalSubmitButton.addEventListener('click', () => {
      element.type = oldType;
      element.click();
      bootstrapModal.hide();
    });

    /**
     * After the modal has been shown, focus on the "Submit" button in the modal
     * so that it can be confirmed with "Enter".
     */
    modal.addEventListener('shown.bs.modal', () => {
      modalSubmitButton.focus();
    });

    modalOpen = true;
    bootstrapModal.show();
  });
};

ready(() => {
  document.querySelectorAll('[data-confirm_submit_title], [data-confirm_submit_text]').forEach(confirmationModal);
});

/**
 * Update iCal URL when alarm settings change (without page reload)
 */
ready(() => {
  const form = document.getElementById('ical-alarm-form');
  if (!form) return;

  const urlEl = document.getElementById('ical-url');
  const checkbox = document.getElementById('ical_alarm_enabled');
  const minutes = document.getElementById('ical_alarm_minutes');
  const baseUrl = form.dataset.baseUrl;

  const updateUrl = () => {
    if (checkbox.checked && minutes.value > 0) {
      urlEl.textContent = `${baseUrl}&alarm=${minutes.value}`;
    } else {
      urlEl.textContent = baseUrl;
    }
  };

  checkbox.addEventListener('change', updateUrl);
  minutes.addEventListener('input', updateUrl);

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    updateUrl();
  });
});

/**
 * Show oauth buttons on welcome title click
 */
ready(() => {
  [
    ['welcome-title', '.registration .d-none'],
    ['settings-title', '.user-settings .nav-item'],
    ['oauth-settings-title', 'table tr.d-none'],
  ].forEach(([id, selector]) => {
    document.getElementById(id)?.addEventListener('click', () => {
      document.querySelectorAll(selector).forEach((element) => {
        element.classList.remove('d-none');
      });
    });
  });
});

/**
 * Set the filter selects to latest state
 *
 * Uses DOMContentLoaded to prevent flickering
 */
ready(() => {
  const collapseElement = document.getElementById('collapseShiftsFilterSelect');
  if (!collapseElement) {
    return;
  }

  const showMoreLess = document.getElementById('showMoreLess');
  showMoreLess.addEventListener('click', (e) => {
    const heightLimited = document.querySelectorAll('#collapseShiftsFilterSelect .selection.limit-height');
    if (heightLimited.length > 0) {
      // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
      heightLimited.forEach((e) => e.classList.remove('limit-height'));
      localStorage.setItem('collapseShiftsFilterExpand', 'opened');
      localStorage.setItem('collapseShiftsFilterSelect', 'show.bs.collapse');
      collapseElement.classList.add('show');
    } else {
      document
        .querySelectorAll('#collapseShiftsFilterSelect .selection')
        // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
        .forEach((e) => e.classList.add('limit-height'));
      localStorage.setItem('collapseShiftsFilterExpand', 'closed');
    }
    e.preventDefault();
  });

  if ((localStorage.getItem('collapseShiftsFilterSelect') || 'hide.bs.collapse') !== 'hide.bs.collapse') {
    collapseElement.classList.add('show');
  }

  if (localStorage.getItem('collapseShiftsFilterExpand') === 'opened') {
    document
      .querySelectorAll('#collapseShiftsFilterSelect .selection.limit-height')
      // biome-ignore lint/suspicious/useIterableCallbackReturn: ...
      .forEach((e) => e.classList.remove('limit-height'));
  }

  /**
   * @param {Event} event
   */
  const onChange = (event) => {
    localStorage.setItem('collapseShiftsFilterSelect', event.type);
  };

  collapseElement.addEventListener('hide.bs.collapse', onChange);
  collapseElement.addEventListener('show.bs.collapse', onChange);
});

/**
 * Show/hide checkboxes for User Driver-Licenses
 */
ready(() => {
  const checkboxElement = document.getElementById('wants_to_drive');
  const drivingLicenseElement = document.getElementById('driving_license');

  if (checkboxElement && drivingLicenseElement) {
    drivingLicenseElement.hidden = !checkboxElement.checked;

    checkboxElement.addEventListener('click', () => {
      drivingLicenseElement.hidden = !checkboxElement.checked;
    });
  }
});

/**
 * Prevent scrolling on # links in menu
 */
ready(() => {
  const elements = document.querySelectorAll('.navbar a[href="#"]');
  elements.forEach((a) => {
    a.addEventListener('click', (e) => {
      e.preventDefault();
    });
  });
});

/**
 * focus select at user angel types add action
 */
ready(() => {
  document.querySelectorAll('#form_user_angel_type_add_user_id').forEach((element) => {
    const innerDiv = element.choices.containerOuter.element;
    if (innerDiv) {
      innerDiv.focus();
    }
  });
});

/**
 * Live reload arrive stead instead of submitting form
 */
ready(() => {
  document.querySelectorAll('form.arrive_form').forEach((element) => {
    element.addEventListener('submit', async (e) => {
      e.preventDefault();
      e.stopPropagation();

      const form = e.target;
      const row = form.parentElement.parentElement;
      const name = row.querySelector('.column_name a');
      const arrived = row.querySelector('.column_arrived');
      const arrival = row.querySelector('.column_rendered_arrival_date');
      const button = form.querySelector('[name="send"]');
      const data = new FormData(e.target);
      data.append('send', '!');

      const response = await fetch(window.location.href, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': data.get('_token'),
        },
        body: data,
      });

      if (!response.ok) {
        console.warn('Broken response, submitting form anyways');
        form.submit();
        return;
      }

      const body = await response.json();
      arrival.innerText = body.arrival_date;
      const newButton = new DOMParser().parseFromString(body.button, 'text/html').body.firstChild;
      button.replaceWith(newButton);

      if (body.state === 'arrived') {
        name.classList.remove('text-muted');
        arrived.innerHTML = '<span class="text-success"><span class="bi bi-check-lg"></span></span>';
        form.querySelector('[name="action"]').value = 'reset';
        confirmationModal(newButton);
      } else {
        name.classList.add('text-muted');
        arrived.innerHTML = '<span class="text-danger"><span class="bi bi-x-lg"></span></span>';
        form.querySelector('[name="action"]').value = 'arrived';
      }
      form.dispatchEvent(new Event('reset'));
    });
  });
});

/**
 * Use browser history for back button
 */
ready(() => {
  if (history.length <= 2) {
    // Newly opened tabs have a history of 2, ignore back there
    // open in new tab is 1 where back does not work any ways
    return;
  }

  document.querySelectorAll('[data-back="true"]').forEach((element) => {
    element.addEventListener('click', (e) => {
      e.preventDefault();
      history.back();
    });
  });
});
