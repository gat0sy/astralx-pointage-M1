import { Navigate, Route, Routes } from 'react-router-dom'
import Header from './components/Header.jsx'
import Accueil from './pages/Accueil.jsx'
import Affectations from './pages/Affectations.jsx'
import Facturation from './pages/Facturation.jsx'
import Gestion from './pages/Gestion.jsx'

export default function App() {
  return (
    <>
      <Header />
      <Routes>
        <Route path="/" element={<Accueil />} />
        <Route path="/affectations" element={<Affectations />} />
        <Route path="/facturation" element={<Facturation />} />
        <Route path="/gestion" element={<Gestion />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </>
  )
}
