import app from 'flarum/admin/app';
import type LogFile from '../models/LogFile';

export default class LogFileState {
  file: any;
  loading: boolean;
  files: LogFile[] = [];
  listLoading: boolean = false;
  listLoaded: boolean = false;
  /** Numbers each list request, so an answer overtaken by a later refresh is dropped. */
  protected listRequest: number = 0;
  /** Where the open file was scrolled to, so leaving the Logs tab and coming back keeps the reader's place. */
  scrollTop: number | null = null;

  constructor() {
    this.file = null;
    this.loading = false;
  }

  loadList() {
    if (!this.listLoaded && !this.listLoading) this.refreshList();
  }

  /**
   * Never rejects: a failed request has already shown Flarum's error alert, and
   * leaves `listLoaded` false so the list can be loaded again.
   */
  refreshList(): Promise<void> {
    const request = ++this.listRequest;

    this.listLoading = true;
    m.redraw();

    return app
      .request<{ data: any[] }>({
        method: 'GET',
        url: app.forum.attribute('apiUrl') + '/logs',
      })
      .then((result) => {
        if (request !== this.listRequest) return;

        const items = Array.isArray(result.data) ? result.data : [result.data];
        this.files = items.map((item) => app.store.pushObject(item) as LogFile);
        this.listLoaded = true;
      })
      .catch(() => {})
      .finally(() => {
        if (request !== this.listRequest) return;

        this.listLoading = false;
        m.redraw();
      });
  }

  loadLogFile(file: LogFile) {
    this.loading = true;
    m.redraw();

    app
      .request({
        method: 'GET',
        url: app.forum.attribute('apiUrl') + '/logs/' + file.id(),
      })
      .then((result) => {
        this.file = result;
        this.scrollTop = null;
        this.loading = false;
        m.redraw();
      })
      .catch(() => {
        this.loading = false;
        m.redraw();
      });
  }

  getFile() {
    return this.file;
  }

  isLoading() {
    return this.loading;
  }

  downloadFile(file: LogFile) {
    const url = app.forum.attribute('apiUrl') + '/logs/download/' + file.id();
    window.open(url, '_blank');
  }

  deleteFile(file: LogFile) {
    if (!confirm(String(app.translator.trans('ianm-log-viewer.admin.viewer.confirm_delete')))) {
      return Promise.resolve();
    }

    return app
      .request({
        method: 'DELETE',
        url: app.forum.attribute('apiUrl') + '/logs/' + file.id(),
      })
      .then(() => {
        // Clear the currently selected file if it was deleted
        if (this.file && this.file.data.id === file.id()) {
          this.file = null;
        }

        this.files = this.files.filter((listed) => listed.id() !== file.id());

        return this.refreshList();
      });
  }
}
