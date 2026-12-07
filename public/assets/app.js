(() => {
  const state = {
    user: null,
    permissions: [],
    csrfToken: "",
    view: "dashboard",
    page: 1,
    search: "",
    status: "",
    timer: null,
    records: [],
    currentRecord: null,
  };

  const labels = {
    dashboard: "Ringkasan",
    properties: "Properti",
    transactions: "Transaksi",
    access: "Akses & role",
  };
  const definitions = {
    properties: {
      title: "Properti",
      singular: "Properti",
      permission: "properties",
      description: "Kelola listing properti untuk dijual dengan detail lengkap dan harga.",
      statusOptions: [["available", "Tersedia"], ["reserved", "Dipesan"], ["sold", "Terjual"]],
      fields: [
        { key: "title", label: "Judul properti", required: true, maxLength: 120, span: true },
        { key: "address", label: "Alamat", required: true, maxLength: 255, span: true },
        { key: "city", label: "Kota", required: true, maxLength: 100 },
        { key: "price", label: "Harga", type: "number", required: true, maxLength: 20 },
        { key: "type", label: "Tipe properti", type: "select", options: [["rumah", "Rumah"], ["apartemen", "Apartemen"], ["villa", "Villa"], ["rumah_kotak", "Rumah Kotak"]] },
        { key: "bedrooms", label: "Kamar tidur", type: "number", maxLength: 3 },
        { key: "bathrooms", label: "Kamar mandi", type: "number", maxLength: 3 },
        { key: "land_area", label: "Luas tanah (m²)", type: "number", maxLength: 10 },
        { key: "building_area", label: "Luas bangunan (m²)", type: "number", maxLength: 10 },
        { key: "description", label: "Deskripsi", type: "textarea", maxLength: 2000, span: true },
        { key: "status", label: "Status", type: "select", options: [["available", "Tersedia"], ["reserved", "Dipesan"], ["sold", "Terjual"]] },
      ],
    },
    transactions: {
      title: "Transaksi",
      singular: "Transaksi",
      permission: "transactions",
      description: "Catat dan pantau transaksi jual beli properti antara pembeli dan penjual.",
      statusOptions: [["pending", "Menunggu"], ["completed", "Selesai"], ["cancelled", "Dibatalkan"]],
      fields: [
        { key: "property_id", label: "Properti", type: "properties", required: true },
        { key: "buyer_id", label: "Pembeli", type: "users", required: true },
        { key: "seller_id", label: "Penjual", type: "users", required: true },
        { key: "transaction_date", label: "Tanggal transaksi", type: "date", required: true },
        { key: "amount", label: "Nominal transaksi", type: "number", required: true, maxLength: 20 },
        { key: "status", label: "Status", type: "select", options: [["pending", "Menunggu"], ["completed", "Selesai"], ["cancelled", "Dibatalkan"]] },
        { key: "notes", label: "Catatan", type: "textarea", maxLength: 1000, span: true },
      ],
    },
  };
  const statusLabels = {
    available: "Tersedia", reserved: "Dipesan", sold: "Terjual",
    pending: "Menunggu", completed: "Selesai", cancelled: "Dibatalkan",
  };
  const permissionLabels = {
    "properties.view": "Melihat properti", "properties.create": "Membuat properti", "properties.update": "Mengubah properti", "properties.delete": "Menghapus properti",
    "transactions.view": "Melihat transaksi", "transactions.create": "Membuat transaksi", "transactions.update": "Mengubah transaksi", "transactions.delete": "Menghapus transaksi",
    manage_access: "Mengelola akses & role",
  };
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const esc = (value) => String(value ?? "").replace(/[&<>"']/g, (char) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
  })[char]);
  const can = (permission) => state.user?.role_key === "admin" || state.permissions.includes(permission);

  async function api(path, options = {}) {
    const method = options.method || "GET";
    const headers = { Accept: "application/json", ...(options.headers || {}) };
    if (options.body !== undefined) headers["Content-Type"] = "application/json";
    if (["POST", "PUT", "PATCH", "DELETE"].includes(method)) headers["X-CSRF-Token"] = state.csrfToken;
    const response = await fetch(path, {
      ...options,
      method,
      headers,
      credentials: "same-origin",
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(result.error || "Permintaan tidak dapat diproses.");
      error.status = response.status;
      throw error;
    }
    return result;
  }

  function showToast(message, isError = false) {
    const toast = $("#toast");
    toast.textContent = message;
    toast.classList.toggle("error", isError);
    toast.classList.add("show");
    window.clearTimeout(showToast.timeout);
    showToast.timeout = window.setTimeout(() => toast.classList.remove("show"), 3200);
  }

  function setLoginVisible(visible) {
    $("#login-screen").hidden = !visible;
    $("#application").hidden = visible;
  }

  function updateUserHeader() {
    $("#user-name").textContent = state.user.name;
    $("#user-role").textContent = state.user.role_name;
    $("#user-avatar").textContent = state.user.name.split(/\s+/).slice(0, 2).map((part) => part[0]).join("").toUpperCase();
    $$(".nav-link[data-permission]").forEach((link) => {
      link.hidden = !can(link.dataset.permission);
    });
  }

  function activateView(view) {
    if (view === "access" && !can("manage_access")) {
      view = "dashboard";
      showToast("Halaman akses hanya tersedia bagi pengelola role.", true);
    }
    if (definitions[view] && !can(`${definitions[view].permission}.view`)) {
      view = "dashboard";
      showToast("Anda tidak memiliki izin untuk membuka halaman tersebut.", true);
    }
    state.view = view;
    state.page = 1;
    state.search = "";
    state.status = "";
    $$(".nav-link").forEach((link) => link.classList.toggle("active", link.dataset.view === view));
    $("#breadcrumb-current").textContent = labels[view] || labels.dashboard;
    $("#sidebar").classList.remove("open");
    renderView();
  }

  async function renderView() {
    const content = $("#app-content");
    content.innerHTML = '<div class="loading">Memuat informasi…</div>';
    if (state.view === "dashboard") return renderDashboard(content);
    if (state.view === "access") return renderAccess(content);
    if (definitions[state.view]) return renderResource(state.view, content);
    return activateView("dashboard");
  }

  async function renderDashboard(content) {
    try {
      const result = await api("/api/dashboard");
      const stats = result.stats || {};
      const statsCards = [
        ["properties", "Total properti", "🏠", "purple"],
        ["transactions", "Total transaksi", "📄", "blue"],
      ].filter(([key]) => Object.prototype.hasOwnProperty.call(stats, key));
      content.innerHTML = `
        <div class="page-heading"><div><p class="eyebrow">DASHBOARD TIM</p><h1>Selamat datang, ${esc(state.user.name.split(" ")[0])} 👋</h1><p>Berikut gambaran aktivitas ruang kerja Anda hari ini.</p></div></div>
        <section class="stat-grid">${statsCards.map(([key, title, icon, color]) => `
          <article class="stat-card"><span class="stat-icon ${color}">${icon}</span><span><small>${title}</small><strong>${Number(stats[key] || 0)}</strong></span></article>`).join("")}</section>
        <div class="dashboard-grid">
          <section class="panel"><div class="panel-header"><div><h2>Transaksi terbaru</h2><p>Transaksi jual beli properti terbaru.</p></div><button class="button button-secondary" data-navigate="transactions">Lihat semua</button></div>
            ${result.recentTransactions?.length ? `<div class="table-wrap"><table class="data-table"><thead><tr><th>Properti</th><th>Pembeli</th><th>Penjual</th><th>Status</th><th>Tanggal</th></tr></thead><tbody>${result.recentTransactions.map((tx) => `<tr><td><div class="primary-cell"><strong>${esc(tx.property_title)}</strong></div></td><td>${esc(tx.buyer_name)}</td><td>${esc(tx.seller_name)}</td><td>${statusPill(tx.status)}</td><td class="date-cell">${esc(tx.transaction_date || "—")}</td></tr>`).join("")}</tbody></table></div>` : `<div class="empty-state">Belum ada transaksi yang dapat ditampilkan.</div>`}
          </section>
          <div class="quick-card"><span class="quick-card-icon">✦</span><span><strong>Marketplace Properti</strong><small>Kelola listing properti dan catat transaksi jual beli dengan terstruktur.</small></span>${can("properties.view") ? '<button class="button button-secondary" data-navigate="properties">Buka properti →</button>' : ""}</div>
        </div>`;
    } catch (error) {
      content.innerHTML = `<div class="empty-state"><strong>Ringkasan belum tersedia</strong>${esc(error.message)}</div>`;
    }
  }

  function statusPill(status) {
    return `<span class="status-pill status-${esc(status)}">${esc(statusLabels[status] || status)}</span>`;
  }

  function priorityLabel(priority) {
    return `<span class="priority priority-${esc(priority)}">${({ low: "Rendah", medium: "Sedang", high: "Tinggi" })[priority] || esc(priority)}</span>`;
  }

  function initials(name) {
    return String(name || "?").trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join("").toUpperCase();
  }

  function resourceRow(entity, record) {
    const actions = [];
    if (can(`${definitions[entity].permission}.update`)) actions.push(`<button class="text-action" data-action="edit" data-id="${record.id}">Ubah</button>`);
    if (can(`${definitions[entity].permission}.delete`)) actions.push(`<button class="text-action danger" data-action="delete" data-id="${record.id}">Hapus</button>`);
    const actionCell = `<td><div class="table-actions">${actions.join("") || '<span class="muted">—</span>'}</div></td>`;
    if (entity === "properties") return `<tr>
      <td><div class="primary-cell"><strong>${esc(record.title)}</strong><small>${esc(record.address)}, ${esc(record.city)}</small></div></td>
      <td>${esc(record.type)}</td><td>${esc(record.price ? new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", minimumFractionDigits: 0 }).format(record.price) : "—")}</td>
      <td>${statusPill(record.status)}</td><td>${esc(record.seller_name || "—")}</td>${actionCell}</tr>`;
    if (entity === "transactions") return `<tr>
      <td><div class="primary-cell"><strong>${esc(record.property_title)}</strong><small>${esc(record.status)}</small></div></td>
      <td>${esc(record.buyer_name)}</td><td>${esc(record.seller_name)}</td>
      <td>${esc(record.transaction_date || "—")}</td><td>${esc(record.amount ? new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", minimumFractionDigits: 0 }).format(record.amount) : "—")}</td>${actionCell}</tr>`;
    return `<tr><td><div class="primary-cell"><strong>${esc(record.title || record.name || "Data")}</strong></div></td><td>${esc(record.city || record.notes || "—")}</td><td>${statusPill(record.status)}</td>${actionCell}</tr>`;
  }

  async function renderResource(entity, content) {
    const definition = definitions[entity];
    const statusFilter = definition.statusOptions.map(([value, label]) => `<option value="${value}" ${state.status === value ? "selected" : ""}>${label}</option>`).join("");
    content.innerHTML = `
      <div class="page-heading"><div><p class="eyebrow">RUANG KERJA / ${definition.title.toUpperCase()}</p><h1>${definition.title}</h1><p>${definition.description}</p></div>
      ${can(`${definition.permission}.create`) ? `<button class="button button-primary" data-action="create">＋ Tambah ${definition.singular.toLowerCase()}</button>` : ""}</div>
      <div class="toolbar"><div class="toolbar-group"><label class="search-box"><span>⌕</span><input id="resource-search" type="search" value="${esc(state.search)}" placeholder="Cari ${definition.title.toLowerCase()}…" aria-label="Cari ${definition.title.toLowerCase()}"></label>
      <select id="resource-status" class="filter-select" aria-label="Filter status"><option value="">Semua status</option>${statusFilter}</select></div>
      <span class="muted" id="result-count"></span></div>
      <section id="resource-panel" class="panel"><div class="loading">Memuat data…</div></section>`;
    $("#resource-search").addEventListener("input", (event) => {
      state.search = event.target.value;
      state.page = 1;
      window.clearTimeout(state.timer);
      state.timer = window.setTimeout(() => loadResource(entity), 250);
    });
    $("#resource-status").addEventListener("change", (event) => {
      state.status = event.target.value;
      state.page = 1;
      loadResource(entity);
    });
    await loadResource(entity);
  }

  async function loadResource(entity) {
    const panel = $("#resource-panel");
    if (!panel) return;
    panel.innerHTML = '<div class="loading">Memuat data…</div>';
    try {
      const params = new URLSearchParams({ page: String(state.page), per_page: "10" });
      if (state.search) params.set("search", state.search);
      if (state.status) params.set("status", state.status);
      const result = await api(`/api/${entity}?${params}`);
      state.records = result.data;
      const definition = definitions[entity];
      const headers = entity === "properties"
        ? ["Judul", "Alamat", "Tipe", "Harga", "Status", "Penjual", "Aksi"]
        : ["Properti", "Pembeli", "Penjual", "Tanggal", "Nominal", "Aksi"];
      const table = result.data.length
        ? `<div class="table-wrap"><table class="data-table"><thead><tr>${headers.map((header) => `<th>${header}</th>`).join("")}</tr></thead><tbody>${result.data.map((record) => resourceRow(entity, record)).join("")}</tbody></table></div>`
        : `<div class="empty-state"><span class="empty-icon">⌕</span><strong>Belum ada ${definition.title.toLowerCase()}</strong><span>${state.search || state.status ? "Coba ubah kata kunci atau filter Anda." : "Tambahkan data pertama untuk memulai."}</span></div>`;
      const pagination = result.pagination;
      panel.innerHTML = `${table}<div class="pagination"><span>Menampilkan ${pagination.total ? (pagination.page - 1) * pagination.per_page + 1 : 0}–${Math.min(pagination.page * pagination.per_page, pagination.total)} dari ${pagination.total} data</span>
        <div class="pagination-actions"><button class="button button-secondary" data-page="${pagination.page - 1}" ${pagination.page <= 1 ? "disabled" : ""}>← Sebelumnya</button><button class="button button-secondary" data-page="${pagination.page + 1}" ${pagination.page >= pagination.pages ? "disabled" : ""}>Berikutnya →</button></div></div>`;
      $("#result-count").textContent = `${pagination.total} data`;
    } catch (error) {
      panel.innerHTML = `<div class="empty-state"><strong>Data gagal dimuat</strong>${esc(error.message)}</div>`;
    }
  }

  async function openRecordDialog(entity, record = null) {
    const definition = definitions[entity];
    state.currentRecord = record;
    const dialog = $("#record-dialog");
    const content = $("#record-dialog-content");
    let fields = definition.fields;
    if (entity === "transactions") {
      try {
        const [properties, users] = await Promise.all([
          api("/api/properties?per_page=100"),
          api("/api/users?per_page=100"),
        ]);
        state.properties = properties.data;
        state.users = users.data;
      } catch (error) {
        showToast(`Daftar properti/pengguna gagal dimuat: ${error.message}`, true);
        return;
      }
    }
    const fieldHtml = fields.map((field) => {
      const value = record?.[field.key] ?? "";
      const required = field.required ? "required" : "";
      const maxLength = field.maxLength ? `maxlength="${field.maxLength}"` : "";
      let control;
      if (field.type === "textarea") {
        control = `<textarea class="field-control" name="${field.key}" ${required} ${maxLength}>${esc(value)}</textarea>`;
      } else if (field.type === "select") {
        control = `<select class="field-control" name="${field.key}">${field.options.map(([key, label]) => `<option value="${key}" ${String(value || field.options[0][0]) === key ? "selected" : ""}>${label}</option>`).join("")}</select>`;
      } else if (field.type === "properties" || field.type === "users") {
        const options = field.type === "properties" ? state.properties : state.users;
        const optionsHtml = options.map((option) => {
          const optionValue = option.id;
          const optionLabel = field.type === "properties" ? option.title : `${option.name} (${option.email})`;
          return `<option value="${optionValue}" ${String(value) === String(optionValue) ? "selected" : ""}>${esc(optionLabel)}</option>`;
        }).join("");
        control = `<select class="field-control" name="${field.key}" ${required}><option value="">${field.type === "properties" ? "Pilih properti" : "Pilih pengguna"}</option>${optionsHtml}</select>`;
      } else {
        control = `<input class="field-control" name="${field.key}" type="${field.type || "text"}" value="${esc(value)}" ${required} ${maxLength}>`;
      }
      return `<label class="field-label ${field.span ? "field-span" : ""}">${field.label}${control}</label>`;
    }).join("");
    content.innerHTML = `<h2 class="modal-heading">${record ? "Ubah" : "Tambah"} ${definition.singular.toLowerCase()}</h2>
      <p class="modal-subheading">Lengkapi informasi di bawah ini, lalu simpan perubahan.</p>
      <form id="record-form"><div class="record-form-grid">${fieldHtml}</div><p id="record-form-error" class="form-error" role="alert"></p>
      <div class="modal-actions"><button class="button button-secondary" type="button" data-close-dialog>Batalkan</button><button class="button button-primary" type="submit">${record ? "Simpan perubahan" : "Buat data"}</button></div></form>`;
    dialog.showModal();
  }

  function updateRecordForm(entity, form) {
    const values = Object.fromEntries(new FormData(form).entries());
    if (entity === "transactions") {
      values.property_id = Number(values.property_id);
      values.buyer_id = Number(values.buyer_id);
      values.seller_id = Number(values.seller_id);
      values.amount = Number(values.amount);
    }
    if (entity === "properties") {
      values.price = Number(values.price);
      values.bedrooms = Number(values.bedrooms) || 0;
      values.bathrooms = Number(values.bathrooms) || 0;
      values.land_area = Number(values.land_area) || 0;
      values.building_area = Number(values.building_area) || 0;
    }
    return values;
  }

  async function saveRecord(entity, form) {
    const button = $('button[type="submit"]', form);
    button.disabled = true;
    $("#record-form-error").textContent = "";
    const record = state.currentRecord;
    const method = record ? "PUT" : "POST";
    const path = `/api/${entity}${record ? `/${record.id}` : ""}`;
    try {
      await api(path, { method, body: updateRecordForm(entity, form) });
      $("#record-dialog").close();
      showToast(`${definitions[entity].singular} berhasil ${record ? "diperbarui" : "ditambahkan"}.`);
      await loadResource(entity);
    } catch (error) {
      $("#record-form-error").textContent = error.message;
      button.disabled = false;
    }
  }

  function openDeleteDialog(entity, id) {
    const record = state.records.find((item) => Number(item.id) === Number(id));
    const dialog = $("#confirm-dialog");
    $("#confirm-dialog-content").innerHTML = `<h2 class="modal-heading">Hapus data ini?</h2>
      <p class="modal-subheading">"${esc(record?.title || record?.name || "Data")}" akan dihapus. Tindakan ini tidak dapat dibatalkan.</p>
      <div class="modal-actions"><button class="button button-secondary" type="button" data-close-dialog>Batalkan</button><button class="button button-danger" type="button" data-confirm-delete="${entity}" data-id="${id}">Ya, hapus</button></div>`;
    dialog.showModal();
  }

  async function deleteRecord(entity, id, button) {
    button.disabled = true;
    try {
      await api(`/api/${entity}/${id}`, { method: "DELETE" });
      $("#confirm-dialog").close();
      showToast("Data berhasil dihapus.");
      await loadResource(entity);
    } catch (error) {
      button.disabled = false;
      showToast(error.message, true);
    }
  }

  async function renderAccess(content) {
    try {
      const [roleResult, userResult] = await Promise.all([
        api("/api/admin/roles"),
        api("/api/admin/users"),
      ]);
      const roleNames = { admin: "Administrator", manager: "Manajer", staff: "Staf" };
      content.innerHTML = `<div class="page-heading"><div><p class="eyebrow">PREFERENSI / KEAMANAN</p><h1>Akses &amp; role</h1><p>Atur cakupan izin dan role akun untuk ruang kerja ini.</p></div></div>
        <p class="access-intro">Izin diterapkan pada endpoint server dan tampilan aplikasi. Role Administrator merupakan role inti yang selalu memiliki akses penuh dan tidak dapat diubah dari halaman ini.</p>
        <div class="access-grid"><section class="panel"><div class="panel-header"><div><h2>Izin berdasarkan role</h2><p>Perubahan izin berlaku untuk akun pada role terkait.</p></div></div>
          <div class="role-grid">${roleResult.roles.map((role) => `<article class="role-card" data-role-card="${esc(role.role_key)}">
            <header class="role-card-header"><span><strong>${esc(roleNames[role.role_key] || role.name)}</strong><small>${role.role_key === "admin" ? "Akses penuh • Role inti" : role.role_key === "manager" ? "Pengelola properti dan transaksi" : "Kolaborator marketplace"}</small></span><span class="role-pill">${esc(role.role_key)}</span></header>
            ${role.role_key === "admin" ? `<p class="core-note">Role inti dilindungi dan selalu memiliki seluruh izin.</p>` : ""}
            <div class="permission-list">${roleResult.permissions.map((permission) => `<label class="permission-row"><span>${esc(permissionLabels[permission.permission_key] || permission.description)}</span>
              <input class="permission-toggle" type="checkbox" data-permission="${esc(permission.permission_key)}" ${role.permissions[permission.permission_key] ? "checked" : ""} ${role.role_key === "admin" ? "disabled" : ""} aria-label="${esc(permissionLabels[permission.permission_key] || permission.description)}"></label>`).join("")}</div>
          </article>`).join("")}</div>
        </section><section class="panel"><div class="panel-header"><div><h2>Penetapan akun</h2><p>Akun Administrator inti tidak dapat diturunkan rolenya.</p></div></div>
          <div class="user-access-list">${userResult.data.map((account) => `<div class="user-access-row"><span><strong>${esc(account.name)}</strong><small>${esc(account.email)}</small></span>
            <select class="user-role-select" data-user-role="${account.id}" ${account.role_key === "admin" || Number(account.id) === Number(state.user.id) ? "disabled" : ""}>
              <option value="manager" ${account.role_key === "manager" ? "selected" : ""}>Manajer</option><option value="staff" ${account.role_key === "staff" ? "selected" : ""}>Staf</option>
              ${account.role_key === "admin" ? '<option value="admin" selected>Admin</option>' : ""}
            </select></div>`).join("")}</div></section></div>`;
    } catch (error) {
      content.innerHTML = `<div class="empty-state"><strong>Pengaturan akses gagal dimuat</strong>${esc(error.message)}</div>`;
    }
  }

  async function saveRolePermissions(roleKey, card) {
    const inputs = $$(".permission-toggle", card);
    inputs.forEach((input) => { input.disabled = true; });
    const granted = inputs.filter((input) => input.checked).map((input) => input.dataset.permission);
    try {
      await api(`/api/admin/roles/${roleKey}/permissions`, { method: "PUT", body: { permissions: granted } });
      showToast("Izin role berhasil diperbarui.");
    } catch (error) {
      showToast(error.message, true);
      await renderView();
      return;
    }
    inputs.forEach((input) => { input.disabled = false; });
  }

  async function changeUserRole(userId, roleKey, select) {
    select.disabled = true;
    try {
      await api(`/api/admin/users/${userId}/role`, { method: "PATCH", body: { role_key: roleKey } });
      showToast("Role akun berhasil diperbarui.");
    } catch (error) {
      showToast(error.message, true);
      await renderView();
      return;
    }
    select.disabled = false;
  }

  $("#login-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const button = $('button[type="submit"]', form);
    const formData = new FormData(form);
    button.disabled = true;
    $("#login-error").textContent = "";
    try {
      const result = await api("/api/login", {
        method: "POST",
        body: { email: formData.get("email"), password: formData.get("password") },
      });
      state.user = result.user;
      state.permissions = result.permissions;
      state.csrfToken = result.csrfToken;
      form.reset();
      setLoginVisible(false);
      updateUserHeader();
      activateView("dashboard");
    } catch (error) {
      $("#login-error").textContent = error.message;
    } finally {
      button.disabled = false;
    }
  });

  $$(".demo-account").forEach((button) => button.addEventListener("click", () => {
    $('input[name="email"]', $("#login-form")).value = button.dataset.email;
    $('input[name="password"]', $("#login-form")).value = button.dataset.password;
    $("#login-form").requestSubmit();
  }));

  $("#logout-button").addEventListener("click", async () => {
    try {
      await api("/api/logout", { method: "POST" });
      state.user = null;
      state.permissions = [];
      const result = await api("/api/session");
      state.csrfToken = result.csrfToken;
      setLoginVisible(true);
    } catch (error) {
      showToast(error.message, true);
    }
  });

  $$(".nav-link").forEach((link) => link.addEventListener("click", () => activateView(link.dataset.view)));
  $("#mobile-menu").addEventListener("click", () => $("#sidebar").classList.toggle("open"));
  $("#app-content").addEventListener("click", (event) => {
    const navigate = event.target.closest("[data-navigate]");
    if (navigate) return activateView(navigate.dataset.navigate);
    const close = event.target.closest("[data-close-dialog]");
    if (close) return close.closest("dialog").close();
    const pageButton = event.target.closest("[data-page]");
    if (pageButton && !pageButton.disabled) {
      state.page = Number(pageButton.dataset.page);
      return loadResource(state.view);
    }
    const action = event.target.closest("[data-action]");
    if (!action) return;
    if (action.dataset.action === "create") return openRecordDialog(state.view);
    if (action.dataset.action === "edit") {
      const record = state.records.find((item) => Number(item.id) === Number(action.dataset.id));
      return openRecordDialog(state.view, record);
    }
    if (action.dataset.action === "delete") return openDeleteDialog(state.view, action.dataset.id);
  });

  $("#record-dialog").addEventListener("submit", (event) => {
    if (event.target.id !== "record-form") return;
    event.preventDefault();
    saveRecord(state.view, event.target);
  });
  $("#confirm-dialog").addEventListener("click", (event) => {
    const button = event.target.closest("[data-confirm-delete]");
    if (button) deleteRecord(button.dataset.confirmDelete, button.dataset.id, button);
  });
  $("#app-content").addEventListener("change", (event) => {
    const permissionInput = event.target.closest("[data-permission]");
    if (permissionInput) return saveRolePermissions(permissionInput.closest("[data-role-card]").dataset.roleCard, permissionInput.closest("[data-role-card]"));
    const roleInput = event.target.closest("[data-user-role]");
    if (roleInput) changeUserRole(roleInput.dataset.userRole, roleInput.value, roleInput);
  });

  (async () => {
    try {
      const result = await api("/api/session");
      state.csrfToken = result.csrfToken;
      if (result.user) {
        state.user = result.user;
        state.permissions = result.permissions;
        setLoginVisible(false);
        updateUserHeader();
        activateView("dashboard");
      } else {
        setLoginVisible(true);
      }
    } catch (error) {
      setLoginVisible(true);
      $("#login-error").textContent = error.message;
    }
  })();
})();
