import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';

export default class LogFileViewer extends Component {
  renderedFile: unknown = null;

  oninit(vnode) {
    super.oninit(vnode);

    this.state = this.attrs.state;
  }

  view() {
    if (!this.state.getFile?.()) {
      return (
        <div className="LogViewerPage--No-File">
          <p>{app.translator.trans('ianm-log-viewer.admin.viewer.no_file_selected')}</p>
        </div>
      );
    }

    const file = this.state.getFile();
    const content = file['data']['attributes']['content'];

    return (
      <div
        className="LogViewerPage--fileContent"
        oncreate={(vnode) => this.scrollToNewest(vnode.dom, file)}
        onupdate={(vnode) => this.scrollToNewest(vnode.dom, file)}
      >
        <pre>{content}</pre>
      </div>
    );
  }

  /**
   * The container is reused when another file opens, so without this it keeps the previous file's position.
   * Each load returns a new response object, so reopening a file also jumps to its newest lines.
   */
  scrollToNewest(el: Element, file: unknown) {
    if (this.renderedFile === file) return;

    this.renderedFile = file;
    el.scrollTop = el.scrollHeight;
  }
}
