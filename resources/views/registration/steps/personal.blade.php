<section class="step card" data-title="פרטים אישיים">
  <h2 class="block-title">טופס בקשת הרשמה</h2>

  <h3 class="sub-title">המסלול</h3>
  <div class="grid">
    <div class="field">
      <label>תאריך הרשמה</label>
      <div class="readonly" data-fill="today"></div>
    </div>
    <div class="field">
      <label for="certificateType">סוג תעודה <span class="req">*</span></label>
      <select id="certificateType" name="certificateType" required>
        <option value="">בחירה</option>
        @foreach (config('registration.certificate_types') as $type)
          <option value="{{ $type }}">{{ $type }}</option>
        @endforeach
      </select>
    </div>
    <div class="field field-wide" data-show-if="certificateType={{ config('registration.certificate_type_detail_trigger') }}">
      <label for="certificateDetails">נא לפרט על הבגרויות שלך <span class="req">*</span></label>
      <input id="certificateDetails" name="certificateDetails" required maxlength="255">
    </div>
    <div class="field field-wide">
      <label for="certificates">העלאת תעודות (לא חובה)</label>
      <input type="file" id="certificates" name="certificates" multiple accept=".pdf,.jpg,.jpeg,.png">
      <small class="hint">PDF / JPG / PNG, עד {{ config('registration.uploads.max_certificates') }} קבצים, עד {{ config('registration.uploads.max_file_kb') / 1024 }}MB לקובץ</small>
    </div>
  </div>

  <h3 class="sub-title">פרטים אישיים</h3>
  <div class="grid">
    <div class="field">
      <label for="birthDate">תאריך לידה <span class="req">*</span></label>
      <input type="text" id="birthDate" name="birthDate" required data-date data-max="today" inputmode="numeric" placeholder="dd/mm/yyyy" maxlength="10" dir="ltr">
    </div>
    <div class="field">
      <label for="birthCountry">ארץ לידה <span class="req">*</span></label>
      <input id="birthCountry" name="birthCountry" required list="countries" value="ישראל" maxlength="60">
      <datalist id="countries">
        @foreach (config('registration.countries') as $country)
          <option value="{{ $country }}">
        @endforeach
      </datalist>
    </div>
    <div class="field" data-show-if="birthCountry!=ישראל">
      <label for="aliyahDate">תאריך עלייה <span class="req">*</span></label>
      <input type="text" id="aliyahDate" name="aliyahDate" required data-date data-max="today" inputmode="numeric" placeholder="dd/mm/yyyy" maxlength="10" dir="ltr">
    </div>
    <fieldset class="field">
      <legend>מגדר <span class="req">*</span></legend>
      <div class="choice-row">
        @foreach (config('registration.genders') as $gender)
          <label class="choice-card"><input type="radio" name="gender" value="{{ $gender }}" @required($loop->first)><span>{{ $gender }}</span></label>
        @endforeach
      </div>
    </fieldset>
  </div>

  <h3 class="sub-title">כתובת מגורים</h3>
  <div class="grid">
    <div class="field">
      <label for="city">ישוב <span class="req">*</span></label>
      <input id="city" name="city" required data-rule="address" maxlength="80" autocomplete="address-level2">
    </div>
    <div class="field">
      <label for="street">רחוב / ת.ד. <span class="req">*</span></label>
      <input id="street" name="street" required data-rule="address" maxlength="80" autocomplete="address-line1">
    </div>
    <div class="field">
      <label for="houseNumber">מספר</label>
      <input id="houseNumber" name="houseNumber" maxlength="10">
    </div>
    <div class="field">
      <label for="zip">מיקוד</label>
      <input id="zip" name="zip" data-rule="zip" inputmode="numeric" maxlength="7" dir="ltr" autocomplete="postal-code">
    </div>
  </div>
</section>
