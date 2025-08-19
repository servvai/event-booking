import { ToastContainer } from "react-toastify";
import Spinner from "../Menu/Spinner";
const PageWrapper = (props) => {
  return (
    <div className="w-full border-l border-gray-200 relative">
      <div className="absolute top-[50vh] left-1/2 transform -translate-x-1/2 -translate-y-1/2">
        {props.loading && <Spinner loading={true} />}
      </div>
      <div
        className={`flex flex-col flex-1 h-full mx-auto px-4 max-w-full sm:max-w-xl md:max-w-3xl lg:max-w-5xl xl:max-w-[1080px] ${
          props.loading ? "loading" : ""
        }`}
      >
        <ToastContainer position="bottom-right" />
        {props.children}
      </div>
    </div>
  );
};
export default PageWrapper;
